document.addEventListener("DOMContentLoaded", () => {
  const button = document.getElementById("resendEmailButton");
  if (!button) return;

  let wait = Number(button.dataset.wait || 0);
  if (!Number.isFinite(wait) || wait <= 0) {
    button.disabled = false;
    button.textContent = "Reenviar o link";
    return;
  }

  const tick = () => {
    if (wait <= 0) {
      button.disabled = false;
      button.textContent = "Reenviar o link";
      return;
    }
    button.disabled = true;
    button.textContent = `Reenviar o link (${wait}s)`;
    wait -= 1;
    window.setTimeout(tick, 1000);
  };

  tick();
});
