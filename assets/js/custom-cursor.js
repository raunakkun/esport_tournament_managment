(() => {
  const cursor = document.getElementById("custom-cursor");
  const glow = document.getElementById("cursor-glow");
  const img = cursor ? cursor.querySelector("img") : null;

  // Skip touch-only devices or if the markup is missing.
  if (!cursor || !glow || !window.matchMedia("(hover: hover) and (pointer: fine)").matches) {
    return;
  }

  let started = false;
  let mouseX = window.innerWidth / 2;
  let mouseY = window.innerHeight / 2;
  let cursorX = mouseX, cursorY = mouseY;
  let glowX = mouseX, glowY = mouseY;
  let speed = 0;

  function start() {
    if (started) return;
    started = true;
    document.documentElement.classList.add("custom-cursor");
    animate();
  }

  // If cursor.png is missing, keep the normal system cursor instead of an invisible one.
  if (img) {
    img.addEventListener("error", () => {
      console.warn("Custom cursor: cursor.png failed to load, using the normal cursor.");
      document.documentElement.classList.remove("custom-cursor");
      cursor.style.display = "none";
      glow.classList.remove("active");
      started = true; // never start
    });
  }

  document.addEventListener("mousemove", (event) => {
    if (!started) {
      cursorX = glowX = mouseX = event.clientX;
      cursorY = glowY = mouseY = event.clientY;
      start();
    }
    mouseX = event.clientX;
    mouseY = event.clientY;

    const distance = Math.hypot(mouseX - cursorX, mouseY - cursorY);
    speed = Math.min(distance / 15, 1);

    if (speed > 0.3) {
      cursor.classList.add("active");
      glow.classList.add("active");
    }
  }, { passive: true });

  // Hide when the mouse leaves the window.
  document.documentElement.addEventListener("mouseleave", () => {
    cursor.style.opacity = "0";
    glow.classList.remove("active");
  });
  document.documentElement.addEventListener("mouseenter", () => {
    cursor.style.opacity = "";
  });

  function animate() {
    cursorX += (mouseX - cursorX) * 0.35;
    cursorY += (mouseY - cursorY) * 0.35;
    glowX += (mouseX - glowX) * 0.13;
    glowY += (mouseY - glowY) * 0.13;

    cursor.style.left = cursorX + "px";
    cursor.style.top = cursorY + "px";
    glow.style.left = glowX + "px";
    glow.style.top = glowY + "px";

    speed *= 0.94;
    if (speed < 0.15) {
      cursor.classList.remove("active");
      glow.classList.remove("active");
    }
    requestAnimationFrame(animate);
  }
})();