// Subtasks: add, tick and delete without reloading the page
const taskList = document.getElementById("taskList");

function updateSummary(box) {
  const items = box.querySelectorAll(".subtask");
  const done = box.querySelectorAll(".subtask-check:checked").length;
  box.querySelector(".subtask-count").textContent = done + "/" + items.length;
}

// Build one subtask row (textContent keeps it safe from XSS)
function buildSubtask(id, title) {
  const item = document.createElement("li");
  item.className = "subtask";
  item.dataset.id = id;

  const check = document.createElement("input");
  check.type = "checkbox";
  check.className = "subtask-check";
  check.setAttribute("aria-label", "Complete subtask: " + title);

  const text = document.createElement("span");
  text.textContent = title;

  const remove = document.createElement("button");
  remove.type = "button";
  remove.className = "subtask-delete";
  remove.setAttribute("aria-label", "Delete subtask: " + title);
  remove.textContent = "\u00D7";

  item.append(check, text, remove);
  return item;
}

taskList.addEventListener("submit", async (event) => {
  if (!event.target.classList.contains("subtask-form")) return;
  event.preventDefault();

  const form = event.target;
  const box = form.closest(".subtasks");
  const title = form.elements.title.value.trim();
  if (title === "") return;

  const result = await bloomPost("/api/subtasks.php", {
    action: "add",
    task_id: form.closest(".task-card").dataset.id,
    title,
  });
  if (!result.ok) {
    toast(result.error, "error");
    return;
  }
  box
    .querySelector(".subtask-items")
    .appendChild(buildSubtask(result.id, title));
  form.reset();
  updateSummary(box);
});

taskList.addEventListener("change", async (event) => {
  if (!event.target.classList.contains("subtask-check")) return;

  const item = event.target.closest(".subtask");
  const result = await bloomPost("/api/subtasks.php", {
    action: "toggle",
    id: item.dataset.id,
  });
  if (!result.ok) {
    event.target.checked = !event.target.checked; // undo
    toast(result.error, "error");
    return;
  }
  item.classList.toggle("done", result.done);
  updateSummary(item.closest(".subtasks"));
});

taskList.addEventListener("click", async (event) => {
  const button = event.target.closest(".subtask-delete");
  if (!button) return;

  const item = button.closest(".subtask");
  const box = item.closest(".subtasks");
  const result = await bloomPost("/api/subtasks.php", {
    action: "delete",
    id: item.dataset.id,
  });
  if (!result.ok) {
    toast(result.error, "error");
    return;
  }
  item.remove();
  updateSummary(box);
});
