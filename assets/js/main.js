// Turn <i data-lucide="..."> tags into icons
if (window.lucide) {
  lucide.createIcons();
}

// Light and dark theme: apply now, then save to the account
function setTheme(theme) {
  document.documentElement.dataset.theme = theme;
  try {
    localStorage.setItem("bloom-theme", theme); // lets the login page match
  } catch (error) {}

  const base = document.querySelector('meta[name="base-url"]')?.content ?? "";
  const csrf = document.querySelector('meta[name="csrf"]')?.content ?? "";
  fetch(base + "/api/settings.php", {
    method: "POST",
    body: new URLSearchParams({ csrf, theme }),
  }).catch(() => {});
}

document.getElementById("themeToggle")?.addEventListener("click", () => {
  setTheme(
    document.documentElement.dataset.theme === "dark" ? "light" : "dark",
  );
});

document.querySelectorAll("[data-set-theme]").forEach((button) => {
  button.addEventListener("click", () => setTheme(button.dataset.setTheme));
});

// Mobile menu
const menuButton = document.getElementById("menuButton");

function setMenu(open) {
  document.body.classList.toggle("menu-open", open);
  menuButton?.setAttribute("aria-expanded", String(open));
}

menuButton?.addEventListener("click", () => setMenu(true));
document
  .getElementById("backdrop")
  ?.addEventListener("click", () => setMenu(false));
document.addEventListener("keydown", (event) => {
  if (event.key === "Escape") setMenu(false);
});
