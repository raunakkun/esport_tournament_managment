"""
Event QR Check-in Scanner  (Pro UI)
Scans a ticket QR with the webcam (or paste the token manually), sends it to
api_checkin.php, and the server marks the player 'checked_in' in the database.
The admin panel shows the change automatically.

Run:  pip install -r requirements.txt   then   python scanner.py

requirements.txt:
    opencv-python
    requests
    Pillow
    customtkinter

Shortcuts:
    Enter  verify typed token      F11  fullscreen      Esc  leave fullscreen
    Ctrl+E export CSV              Ctrl+L clear log     M    mute / unmute
    C      switch camera           Ctrl+K focus the token box
"""
import csv
import queue
import threading
import time
from datetime import datetime
from tkinter import filedialog, messagebox

import customtkinter as ctk
import cv2
import requests
from PIL import Image

# ---------- CHANGE THESE ----------
API_URL = "http://localhost:8000/respawncrew/api_checkin.php"   # or http://localhost/yoursite/api_checkin.php
API_KEY = "CHANGE_ME_another_long_random_string_for_scanner_app"  # same as SCANNER_API_KEY
CAMERA_INDEX = 0
APP_TITLE = "RespawnCrew  |  Check-in Scanner"
# ----------------------------------

VIDEO_W, VIDEO_H = 640, 480
DEBOUNCE_SECONDS = 4          # same QR ignored for this long
RESET_BANNER_AFTER_MS = 6000  # banner goes back to READY
MAX_HISTORY = 150

BG = "#0b1020"
CARD = "#131a2e"
CARD_2 = "#1a2340"
BORDER = "#26314f"
TEXT = "#e5e9f5"
MUTED = "#8b96b8"
ACCENT = "#6366f1"

# status -> (colour, label, icon)
STATUS = {
    "ok":           ("#16a34a", "CHECKED IN",         "✔"),
    "already":      ("#d97706", "ALREADY CHECKED IN", "!"),
    "invalid":      ("#dc2626", "INVALID QR",         "✖"),
    "unpaid":       ("#dc2626", "NOT PAID",           "✖"),
    "cancelled":    ("#dc2626", "CANCELLED",          "✖"),
    "disqualified": ("#dc2626", "DISQUALIFIED",       "✖"),
    "closed":       ("#dc2626", "EVENT CLOSED",       "✖"),
    "error":        ("#6b7280", "ERROR",              "?"),
}
IDLE = ("#334155", "READY TO SCAN", "▣")
BUSY = ("#2563eb", "VERIFYING...", "…")

ctk.set_appearance_mode("dark")
ctk.set_default_color_theme("blue")


class App(ctk.CTk):
    def __init__(self):
        super().__init__()
        self.title(APP_TITLE)
        self.configure(fg_color=BG)
        self.geometry("1280x780")
        self.minsize(1100, 700)

        # ---- state ----
        self.cam_index = CAMERA_INDEX
        self.cap = None
        self.detector = cv2.QRCodeDetector()
        self.last_token, self.last_time = "", 0.0
        self.results = queue.Queue()
        self.log = []                       # rows for CSV export
        self.history_rows = []
        self.counts = {"ok": 0, "already": 0, "rejected": 0, "total": 0}
        self.sound_on = True
        self.frame_i = 0
        self.last_points = None
        self.points_until = 0.0
        self.reset_job = None
        self.scan_y = 0
        self.fullscreen = False
        self.server_ok = None

        self._build_ui()
        self._open_camera()
        self._bind_keys()

        self.protocol("WM_DELETE_WINDOW", self.close)
        self._tick_clock()
        self._ping_server()
        self.loop()
        self.poll_results()

    # ------------------------------------------------------------------ UI
    def _build_ui(self):
        self.grid_columnconfigure(0, weight=3)
        self.grid_columnconfigure(1, weight=2, minsize=430)
        self.grid_rowconfigure(1, weight=1)

        # ---------- top bar ----------
        top = ctk.CTkFrame(self, fg_color=CARD, corner_radius=0, height=60)
        top.grid(row=0, column=0, columnspan=2, sticky="ew")
        top.grid_columnconfigure(1, weight=1)
        ctk.CTkLabel(top, text="▣  Check-in Scanner", font=("Segoe UI", 22, "bold"),
                     text_color=TEXT).grid(row=0, column=0, padx=20, pady=14)

        self.status_pill = ctk.CTkLabel(top, text="●  checking server...", font=("Segoe UI", 12, "bold"),
                                        text_color=MUTED)
        self.status_pill.grid(row=0, column=1, sticky="w", padx=10)

        self.clock = ctk.CTkLabel(top, text="", font=("Consolas", 16, "bold"), text_color=MUTED)
        self.clock.grid(row=0, column=2, padx=20)

        # ---------- left: camera ----------
        left = ctk.CTkFrame(self, fg_color="transparent")
        left.grid(row=1, column=0, sticky="nsew", padx=(16, 8), pady=16)
        left.grid_rowconfigure(0, weight=1)
        left.grid_columnconfigure(0, weight=1)

        cam_card = ctk.CTkFrame(left, fg_color=CARD, corner_radius=18, border_width=3, border_color=BORDER)
        cam_card.grid(row=0, column=0, sticky="nsew")
        cam_card.grid_rowconfigure(0, weight=1)
        cam_card.grid_columnconfigure(0, weight=1)
        self.cam_card = cam_card

        self.video = ctk.CTkLabel(cam_card, text="Starting camera...", font=("Segoe UI", 16),
                                  text_color=MUTED, fg_color="#000000", corner_radius=12)
        self.video.grid(row=0, column=0, padx=14, pady=(14, 8), sticky="nsew")

        ctrl = ctk.CTkFrame(cam_card, fg_color="transparent")
        ctrl.grid(row=1, column=0, pady=(0, 12))
        self.cam_label = ctk.CTkLabel(ctrl, text="", text_color=MUTED, font=("Segoe UI", 12))
        self.cam_label.pack(side="left", padx=10)
        ctk.CTkButton(ctrl, text="⟳  Switch camera (C)", width=160, fg_color=CARD_2, hover_color=BORDER,
                      command=self.switch_camera).pack(side="left", padx=6)
        self.sound_btn = ctk.CTkButton(ctrl, text="🔊  Sound on (M)", width=150, fg_color=CARD_2,
                                       hover_color=BORDER, command=self.toggle_sound)
        self.sound_btn.pack(side="left", padx=6)
        ctk.CTkButton(ctrl, text="⛶  Fullscreen (F11)", width=150, fg_color=CARD_2, hover_color=BORDER,
                      command=self.toggle_fullscreen).pack(side="left", padx=6)

        # manual entry
        man = ctk.CTkFrame(left, fg_color=CARD, corner_radius=18)
        man.grid(row=1, column=0, sticky="ew", pady=(14, 0))
        man.grid_columnconfigure(0, weight=1)
        self.entry = ctk.CTkEntry(man, placeholder_text="Paste ticket token and press Enter...",
                                  height=44, font=("Consolas", 13), fg_color=CARD_2, border_color=BORDER)
        self.entry.grid(row=0, column=0, sticky="ew", padx=(14, 8), pady=14)
        self.entry.bind("<Return>", lambda e: self.manual())
        ctk.CTkButton(man, text="Verify", width=110, height=44, font=("Segoe UI", 14, "bold"),
                      fg_color=ACCENT, hover_color="#4f46e5", command=self.manual
                      ).grid(row=0, column=1, padx=(0, 14), pady=14)

        # ---------- right panel ----------
        right = ctk.CTkFrame(self, fg_color="transparent")
        right.grid(row=1, column=1, sticky="nsew", padx=(8, 16), pady=16)
        right.grid_columnconfigure(0, weight=1)
        right.grid_rowconfigure(2, weight=1)

        # result card
        self.result_card = ctk.CTkFrame(right, fg_color=CARD, corner_radius=18, border_width=3,
                                        border_color=BORDER)
        self.result_card.grid(row=0, column=0, sticky="ew")
        self.result_card.grid_columnconfigure(0, weight=1)

        self.banner = ctk.CTkFrame(self.result_card, fg_color=IDLE[0], corner_radius=14)
        self.banner.grid(row=0, column=0, sticky="ew", padx=14, pady=(14, 8))
        self.banner.grid_columnconfigure(1, weight=1)
        self.banner_icon = ctk.CTkLabel(self.banner, text=IDLE[2], font=("Segoe UI", 38, "bold"),
                                        text_color="white", width=70)
        self.banner_icon.grid(row=0, column=0, padx=(10, 0), pady=14)
        self.banner_text = ctk.CTkLabel(self.banner, text=IDLE[1], font=("Segoe UI", 24, "bold"),
                                        text_color="white", anchor="w")
        self.banner_text.grid(row=0, column=1, sticky="ew", padx=6)

        self.name_lbl = ctk.CTkLabel(self.result_card, text="Show a QR to the camera",
                                     font=("Segoe UI", 20, "bold"), text_color=TEXT, anchor="w",
                                     wraplength=380, justify="left")
        self.name_lbl.grid(row=1, column=0, sticky="ew", padx=18, pady=(4, 0))
        self.event_lbl = ctk.CTkLabel(self.result_card, text="", font=("Segoe UI", 13),
                                      text_color=MUTED, anchor="w", wraplength=380, justify="left")
        self.event_lbl.grid(row=2, column=0, sticky="ew", padx=18)

        tiles = ctk.CTkFrame(self.result_card, fg_color="transparent")
        tiles.grid(row=3, column=0, sticky="ew", padx=14, pady=8)
        tiles.grid_columnconfigure((0, 1), weight=1)
        self.seats_tile = self._tile(tiles, "SEATS", 0)
        self.booking_tile = self._tile(tiles, "BOOKING #", 1)

        self.msg_lbl = ctk.CTkLabel(self.result_card, text="", font=("Segoe UI", 13), text_color=MUTED,
                                    anchor="w", wraplength=380, justify="left")
        self.msg_lbl.grid(row=4, column=0, sticky="ew", padx=18, pady=(0, 14))

        # stats
        stats = ctk.CTkFrame(right, fg_color="transparent")
        stats.grid(row=1, column=0, sticky="ew", pady=12)
        stats.grid_columnconfigure((0, 1, 2, 3), weight=1)
        self.stat_ok = self._stat(stats, "Checked in", "#22c55e", 0)
        self.stat_already = self._stat(stats, "Duplicates", "#f59e0b", 1)
        self.stat_rej = self._stat(stats, "Rejected", "#ef4444", 2)
        self.stat_total = self._stat(stats, "Total scans", "#818cf8", 3)

        # history
        hist = ctk.CTkFrame(right, fg_color=CARD, corner_radius=18)
        hist.grid(row=2, column=0, sticky="nsew")
        hist.grid_rowconfigure(1, weight=1)
        hist.grid_columnconfigure(0, weight=1)
        head = ctk.CTkFrame(hist, fg_color="transparent")
        head.grid(row=0, column=0, sticky="ew", padx=14, pady=(12, 0))
        head.grid_columnconfigure(0, weight=1)
        ctk.CTkLabel(head, text="Scan history", font=("Segoe UI", 16, "bold"), text_color=TEXT
                     ).grid(row=0, column=0, sticky="w")
        ctk.CTkButton(head, text="Export CSV", width=96, height=28, fg_color=CARD_2, hover_color=BORDER,
                      command=self.export_csv).grid(row=0, column=1, padx=4)
        ctk.CTkButton(head, text="Clear", width=70, height=28, fg_color=CARD_2, hover_color=BORDER,
                      command=self.clear_log).grid(row=0, column=2)

        self.hist_frame = ctk.CTkScrollableFrame(hist, fg_color="transparent")
        self.hist_frame.grid(row=1, column=0, sticky="nsew", padx=6, pady=8)
        self.empty_lbl = ctk.CTkLabel(self.hist_frame, text="No scans yet", text_color=MUTED)
        self.empty_lbl.pack(pady=30)

    def _tile(self, parent, title, col):
        f = ctk.CTkFrame(parent, fg_color=CARD_2, corner_radius=12)
        f.grid(row=0, column=col, sticky="ew", padx=4)
        ctk.CTkLabel(f, text=title, font=("Segoe UI", 10, "bold"), text_color=MUTED).pack(pady=(8, 0))
        v = ctk.CTkLabel(f, text="-", font=("Segoe UI", 22, "bold"), text_color=TEXT)
        v.pack(pady=(0, 8))
        return v

    def _stat(self, parent, title, color, col):
        f = ctk.CTkFrame(parent, fg_color=CARD, corner_radius=14)
        f.grid(row=0, column=col, sticky="ew", padx=4)
        v = ctk.CTkLabel(f, text="0", font=("Segoe UI", 28, "bold"), text_color=color)
        v.pack(pady=(10, 0))
        ctk.CTkLabel(f, text=title, font=("Segoe UI", 11), text_color=MUTED).pack(pady=(0, 10))
        return v

    def _bind_keys(self):
        self.bind("<F11>", lambda e: self.toggle_fullscreen())
        self.bind("<Escape>", lambda e: self.toggle_fullscreen(False))
        self.bind("<Control-e>", lambda e: self.export_csv())
        self.bind("<Control-l>", lambda e: self.clear_log())
        self.bind("<Control-k>", lambda e: self.entry.focus_set())
        self.bind("<Key-m>", lambda e: self._key_if_not_typing(self.toggle_sound))
        self.bind("<Key-c>", lambda e: self._key_if_not_typing(self.switch_camera))

    def _key_if_not_typing(self, fn):
        if self.focus_get() is not getattr(self.entry, "_entry", None):
            fn()

    # -------------------------------------------------------------- camera
    def _open_camera(self):
        if self.cap is not None:
            self.cap.release()
        self.cap = cv2.VideoCapture(self.cam_index)
        if self.cap.isOpened():
            self.cap.set(cv2.CAP_PROP_FRAME_WIDTH, 1280)
            self.cap.set(cv2.CAP_PROP_FRAME_HEIGHT, 720)
            self.cam_label.configure(text=f"Camera {self.cam_index}")
        else:
            self.cam_label.configure(text=f"Camera {self.cam_index} not found")
            self.video.configure(image=None, text="Camera not found\nPaste tokens manually below",
                                 text_color="#f87171")

    def switch_camera(self):
        self.cam_index = (self.cam_index + 1) % 4
        self._open_camera()

    def loop(self):
        if self.cap is not None and self.cap.isOpened():
            ok, frame = self.cap.read()
            if ok:
                self.frame_i += 1
                h, w = frame.shape[:2]
                # detect on every 2nd frame to keep the UI smooth
                if self.frame_i % 2 == 0:
                    try:
                        data, pts, _ = self.detector.detectAndDecode(frame)
                    except cv2.error:
                        data, pts = "", None
                    if pts is not None:
                        self.last_points = (pts.reshape(-1, 2) * [VIDEO_W / w, VIDEO_H / h]).astype(int)
                        self.points_until = time.time() + 0.35
                    if data:
                        self.handle(data)
                small = cv2.resize(frame, (VIDEO_W, VIDEO_H))
                self._draw_overlay(small)
                rgb = cv2.cvtColor(small, cv2.COLOR_BGR2RGB)
                img = ctk.CTkImage(light_image=Image.fromarray(rgb), dark_image=Image.fromarray(rgb),
                                   size=(VIDEO_W, VIDEO_H))
                self.video.configure(image=img, text="")
                self.video.image = img
        self.after(30, self.loop)

    def _draw_overlay(self, img):
        # scanning frame corners
        size, th, col = 150, 5, (241, 102, 99)  # BGR of indigo
        cx, cy = VIDEO_W // 2, VIDEO_H // 2
        x1, y1, x2, y2 = cx - size, cy - size, cx + size, cy + size
        for (x, y, dx, dy) in ((x1, y1, 1, 1), (x2, y1, -1, 1), (x1, y2, 1, -1), (x2, y2, -1, -1)):
            cv2.line(img, (x, y), (x + dx * 40, y), col, th)
            cv2.line(img, (x, y), (x, y + dy * 40), col, th)
        # moving scan line
        self.scan_y = (self.scan_y + 4) % (size * 2)
        yy = y1 + self.scan_y
        overlay = img.copy()
        cv2.line(overlay, (x1 + 6, yy), (x2 - 6, yy), col, 3)
        cv2.addWeighted(overlay, 0.6, img, 0.4, 0, img)
        # detected QR outline
        if self.last_points is not None and time.time() < self.points_until:
            cv2.polylines(img, [self.last_points.reshape(-1, 1, 2)], True, (94, 197, 34), 4)

    # ------------------------------------------------------------ scanning
    def manual(self):
        t = self.entry.get().strip()
        if t:
            self.handle(t, force=True)
            self.entry.delete(0, "end")

    def handle(self, token, force=False):
        now = time.time()
        # ignore the same QR for a few seconds so one scan = one request
        if not force and token == self.last_token and now - self.last_time < DEBOUNCE_SECONDS:
            return
        self.last_token, self.last_time = token, now
        self._set_banner(*BUSY, border="#2563eb")
        threading.Thread(target=self._request, args=(token,), daemon=True).start()

    def _request(self, token):
        """Runs in a worker thread so the camera never freezes."""
        try:
            r = requests.post(API_URL, data={"token": token}, headers={"X-Scanner-Key": API_KEY},
                              timeout=8, allow_redirects=False)
            print("\n===== API DEBUG =====")
            print("URL:", r.url, "| HTTP:", r.status_code, "| Type:", r.headers.get("Content-Type"))
            print("BODY:", repr(r.text[:500]))
            print("=====================\n")
            try:
                res = r.json()
            except ValueError:
                hint = ""
                if 300 <= r.status_code < 400:
                    hint = f" Redirected to {r.headers.get('Location')} (wrong URL or login required)."
                res = {"status": "error",
                       "message": f"Server did not return JSON (HTTP {r.status_code}).{hint} See terminal for the body."}
        except Exception as ex:
            res = {"status": "error", "message": f"Cannot reach server: {ex}"}
        self.results.put((token, res))

    def poll_results(self):
        try:
            while True:
                token, res = self.results.get_nowait()
                self.show_result(token, res)
        except queue.Empty:
            pass
        self.after(60, self.poll_results)

    def show_result(self, token, res):
        status = res.get("status", "error")
        if status not in STATUS:
            status = "error"
        color, label, icon = STATUS[status]
        self._set_banner(color, label, icon, border=color)

        name = res.get("name")
        self.name_lbl.configure(text=name if name else label.title())
        self.event_lbl.configure(text=res.get("event", "") if name else "")
        self.seats_tile.configure(text=str(res.get("seats", "-")))
        self.booking_tile.configure(text=f"#{res['booking_id']}" if res.get("booking_id") else "-")
        self.msg_lbl.configure(text=res.get("message", ""))

        self.counts["total"] += 1
        if status == "ok":
            self.counts["ok"] += 1
        elif status == "already":
            self.counts["already"] += 1
        else:
            self.counts["rejected"] += 1
        self.stat_ok.configure(text=str(self.counts["ok"]))
        self.stat_already.configure(text=str(self.counts["already"]))
        self.stat_rej.configure(text=str(self.counts["rejected"]))
        self.stat_total.configure(text=str(self.counts["total"]))

        self._add_history(status, color, label, res, token)
        self.beep(status)
        self.flash(color)

        if self.reset_job:
            self.after_cancel(self.reset_job)
        self.reset_job = self.after(RESET_BANNER_AFTER_MS, self.reset_idle)

    def _set_banner(self, color, label, icon, border=BORDER):
        self.banner.configure(fg_color=color)
        self.banner_text.configure(text=label)
        self.banner_icon.configure(text=icon)
        self.result_card.configure(border_color=border)
        self.cam_card.configure(border_color=border)

    def flash(self, color, n=6):
        """Blink the camera border so a result is impossible to miss."""
        def step(i):
            self.cam_card.configure(border_color=color if i % 2 == 0 else BORDER)
            if i < n:
                self.after(110, step, i + 1)
            else:
                self.cam_card.configure(border_color=color)
        step(0)

    def reset_idle(self):
        self._set_banner(*IDLE, border=BORDER)
        self.name_lbl.configure(text="Show a QR to the camera")
        self.event_lbl.configure(text="")
        self.seats_tile.configure(text="-")
        self.booking_tile.configure(text="-")
        self.msg_lbl.configure(text="")

    # ------------------------------------------------------------- history
    def _add_history(self, status, color, label, res, token):
        stamp = datetime.now()
        name = res.get("name") or "-"
        self.log.append({
            "time": stamp.strftime("%Y-%m-%d %H:%M:%S"), "status": status, "name": res.get("name", ""),
            "event": res.get("event", ""), "seats": res.get("seats", ""),
            "booking_id": res.get("booking_id", ""), "message": res.get("message", ""),
            "token": token,
        })
        if self.empty_lbl.winfo_exists():
            self.empty_lbl.pack_forget()

        row = ctk.CTkFrame(self.hist_frame, fg_color=CARD_2, corner_radius=10)
        if self.history_rows:
            row.pack(fill="x", padx=4, pady=3, before=self.history_rows[0])
        else:
            row.pack(fill="x", padx=4, pady=3)
        self.history_rows.insert(0, row)
        row.grid_columnconfigure(1, weight=1)

        ctk.CTkLabel(row, text="●", text_color=color, font=("Segoe UI", 18), width=26
                     ).grid(row=0, column=0, rowspan=2, padx=(8, 0))
        ctk.CTkLabel(row, text=name if name != "-" else label, font=("Segoe UI", 13, "bold"),
                     text_color=TEXT, anchor="w").grid(row=0, column=1, sticky="ew", padx=6, pady=(6, 0))
        sub = label + (f"  ·  {res.get('event')}" if res.get("event") else "")
        ctk.CTkLabel(row, text=sub, font=("Segoe UI", 11), text_color=MUTED, anchor="w"
                     ).grid(row=1, column=1, sticky="ew", padx=6, pady=(0, 6))
        ctk.CTkLabel(row, text=stamp.strftime("%H:%M:%S"), font=("Consolas", 11), text_color=MUTED
                     ).grid(row=0, column=2, rowspan=2, padx=10)

        while len(self.history_rows) > MAX_HISTORY:
            self.history_rows.pop().destroy()

    def clear_log(self):
        if not self.log:
            return
        if not messagebox.askyesno("Clear", "Clear the session history and counters?"):
            return
        for r in self.history_rows:
            r.destroy()
        self.history_rows.clear()
        self.log.clear()
        self.counts = {"ok": 0, "already": 0, "rejected": 0, "total": 0}
        for lbl in (self.stat_ok, self.stat_already, self.stat_rej, self.stat_total):
            lbl.configure(text="0")
        self.empty_lbl.pack(pady=30)

    def export_csv(self):
        if not self.log:
            messagebox.showinfo("Export", "Nothing to export yet.")
            return
        path = filedialog.asksaveasfilename(
            defaultextension=".csv", filetypes=[("CSV", "*.csv")],
            initialfile=f"checkins_{datetime.now():%Y%m%d_%H%M}.csv")
        if not path:
            return
        with open(path, "w", newline="", encoding="utf-8") as f:
            w = csv.DictWriter(f, fieldnames=list(self.log[0].keys()))
            w.writeheader()
            w.writerows(self.log)
        messagebox.showinfo("Export", f"Saved {len(self.log)} rows to\n{path}")

    # --------------------------------------------------------------- misc
    def toggle_sound(self):
        self.sound_on = not self.sound_on
        self.sound_btn.configure(text="🔊  Sound on (M)" if self.sound_on else "🔇  Sound off (M)")

    def toggle_fullscreen(self, state=None):
        self.fullscreen = (not self.fullscreen) if state is None else state
        self.attributes("-fullscreen", self.fullscreen)

    def beep(self, status):
        if not self.sound_on:
            return

        def play():
            try:
                import winsound
                if status == "ok":
                    winsound.Beep(1000, 120)
                    winsound.Beep(1500, 160)
                elif status == "already":
                    winsound.Beep(800, 200)
                    winsound.Beep(800, 200)
                else:
                    winsound.Beep(300, 450)
            except Exception:
                print("\a", end="")
        threading.Thread(target=play, daemon=True).start()

    def _tick_clock(self):
        self.clock.configure(text=datetime.now().strftime("%a %d %b  %H:%M:%S"))
        self.after(1000, self._tick_clock)

    def _ping_server(self):
        def work():
            try:
                requests.get(API_URL, headers={"X-Scanner-Key": API_KEY}, timeout=4, allow_redirects=False)
                ok = True
            except Exception:
                ok = False
            self.after(0, self._set_server, ok)
        threading.Thread(target=work, daemon=True).start()
        self.after(15000, self._ping_server)

    def _set_server(self, ok):
        if ok:
            self.status_pill.configure(text="●  Server online", text_color="#22c55e")
        else:
            self.status_pill.configure(text="●  Server unreachable", text_color="#ef4444")

    def close(self):
        if self.cap is not None:
            self.cap.release()
        self.destroy()


if __name__ == "__main__":
    App().mainloop()