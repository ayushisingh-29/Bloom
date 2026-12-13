// Shared helpers: sending requests and showing toast messages
const BLOOM = {
  base: document.querySelector('meta[name="base-url"]')?.content ?? "",
  csrf: document.querySelector('meta[name="csrf"]')?.content ?? "",
};

async function bloomPost(path, data) {
  const body = new URLSearchParams({ csrf: BLOOM.csrf, ...data });
  try {
    const response = await fetch(BLOOM.base + path, { method: "POST", body });
    return await response.json();
  } catch (error) {
    return { ok: false, error: "Network problem. Please try again." };
  }
}

function toast(message, kind = "success") {
  const box = document.createElement("div");
  box.className = "toast " + kind;
  box.setAttribute("role", "status");
  box.textContent = message;
  document.body.appendChild(box);
  setTimeout(() => box.remove(), 3200);
}

// Show a toast that was saved just before a page reload
try {
  const saved = sessionStorage.getItem("bloom-toast");
  if (saved) {
    sessionStorage.removeItem("bloom-toast");
    toast(saved);
  }
} catch (error) {}

function toastAfterReload(message) {
  try {
    sessionStorage.setItem("bloom-toast", message);
  } catch (error) {}
  location.reload();
}
