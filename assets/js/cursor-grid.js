(() => {
  const canvas = document.getElementById("cursor-grid");
  if (!canvas) {
    console.warn("Respawn Crew grid: #cursor-grid canvas was not found.");
    return;
  }

  const ctx = canvas.getContext("2d", { alpha: true });
  if (!ctx) return;

  // Larger spacing = larger grid cells. Increase to 54 for an even wider grid.
  const spacing = 48;
  const radius = 210;
  const strength = 58;
  const sampleStep = 5;

  let width = 0;
  let height = 0;
  let dpr = 1;
  let rafId = 0;

  const pointer = { x: -10000, y: -10000 };
  const smoothPointer = { x: -10000, y: -10000 };
  let pointerInside = false;

  function resize() {
    dpr = Math.min(window.devicePixelRatio || 1, 2);
    width = window.innerWidth;
    height = window.innerHeight;

    canvas.width = Math.round(width * dpr);
    canvas.height = Math.round(height * dpr);
    canvas.style.width = width + "px";
    canvas.style.height = height + "px";

    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    requestDraw();
  }

  function warp(x, y) {
    const dx = x - smoothPointer.x;
    const dy = y - smoothPointer.y;
    const distance = Math.hypot(dx, dy);

    if (!pointerInside || distance >= radius || distance < 0.001) {
      return { x, y };
    }

    const falloff = 1 - distance / radius;
    const force = strength * falloff * falloff;

    // Push the grid away from the cursor, matching the standalone demo.
    return {
      x: x + (dx / distance) * force,
      y: y + (dy / distance) * force
    };
  }

  function drawGridLine(vertical, fixedPosition) {
    ctx.beginPath();

    const length = vertical ? height : width;
    for (let pos = 0; pos <= length; pos += sampleStep) {
      const p = vertical
        ? warp(fixedPosition, pos)
        : warp(pos, fixedPosition);

      if (pos === 0) ctx.moveTo(p.x, p.y);
      else ctx.lineTo(p.x, p.y);
    }

    ctx.stroke();
  }

  function draw() {
    rafId = 0;
    ctx.clearRect(0, 0, width, height);

    // Smooth cursor follow. This is deliberately active on every pointer move.
    smoothPointer.x += (pointer.x - smoothPointer.x) * 0.16;
    smoothPointer.y += (pointer.y - smoothPointer.y) * 0.16;

    ctx.lineWidth = 1;
    ctx.strokeStyle = "rgba(255, 140, 60, 0.22)";

    for (let x = 0; x <= width; x += spacing) {
      drawGridLine(true, x);
    }
    for (let y = 0; y <= height; y += spacing) {
      drawGridLine(false, y);
    }

    const stillMoving =
      Math.abs(pointer.x - smoothPointer.x) > 0.15 ||
      Math.abs(pointer.y - smoothPointer.y) > 0.15;

    // Continue only while the cursor is settling; redraw again on the next move.
    if (stillMoving) requestDraw();
  }

  function requestDraw() {
    if (!rafId) rafId = requestAnimationFrame(draw);
  }

  // Capture pointer movement even when the cursor is over links, cards or buttons.
  window.addEventListener("pointermove", (event) => {
    pointer.x = event.clientX;
    pointer.y = event.clientY;
    pointerInside = true;
    requestDraw();
  }, { passive: true, capture: true });

  document.documentElement.addEventListener("mouseleave", () => {
    pointerInside = false;
    pointer.x = -10000;
    pointer.y = -10000;
    requestDraw();
  });

  window.addEventListener("blur", () => {
    pointerInside = false;
    pointer.x = -10000;
    pointer.y = -10000;
    requestDraw();
  });

  window.addEventListener("resize", resize, { passive: true });
  resize();
})();