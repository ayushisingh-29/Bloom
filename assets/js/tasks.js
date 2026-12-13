const addDialog = document.getElementById("addDialog");
const deleteDialog = document.getElementById("deleteDialog");
const categoryDialog = document.getElementById("categoryDialog");
const taskForm = document.getElementById("addForm");
const list = document.getElementById("taskList");
let taskToDelete = null;

// Close buttons on every pop-up
document.querySelectorAll("[data-close]").forEach((button) => {
  button.addEventListener("click", () => button.closest("dialog").close());
});

// Open the task form empty (new) or filled in (edit)
function openTaskForm(card) {
  taskForm.reset();
  taskForm.elements.id.value = card ? card.dataset.id : "";
  document.getElementById("taskDialogTitle").textContent = card
    ? "Edit task"
    : "New task";

  if (card) {
    taskForm.elements.title.value = card.dataset.title;
    taskForm.elements.description.value = card.dataset.description;
    taskForm.elements.due_date.value = card.dataset.dueDate;
    taskForm.elements.due_time.value = card.dataset.dueTime;
    taskForm.elements.priority.value = card.dataset.priority;
    taskForm.elements.recurrence.value = card.dataset.recurrence;
    taskForm.elements.category_id.value =
      card.dataset.category === "0" ? "" : card.dataset.category;
  }
  addDialog.showModal();
}

document
  .getElementById("addTask")
  .addEventListener("click", () => openTaskForm(null));

// Save a new or edited task
taskForm.addEventListener("submit", async (event) => {
  event.preventDefault();
  const data = Object.fromEntries(new FormData(taskForm));
  const editing = data.id !== "";
  const result = await bloomPost("/api/tasks.php", {
    ...data,
    action: editing ? "edit" : "add",
  });

  if (result.ok) {
    toastAfterReload(editing ? "Task updated." : "Task added.");
  } else {
    toast(result.error, "error");
  }
});

// New category
document.getElementById("addCategory").addEventListener("click", () => {
  document.getElementById("categoryForm").reset();
  categoryDialog.showModal();
});

document
  .getElementById("categoryForm")
  .addEventListener("submit", async (event) => {
    event.preventDefault();
    const name = new FormData(event.target).get("name");
    const result = await bloomPost("/api/categories.php", {
      action: "add",
      name,
    });

    if (result.ok) {
      toastAfterReload("Category created.");
    } else {
      toast(result.error, "error");
    }
  });

// Apply the dropdown filters straight away
document.querySelectorAll(".toolbar select").forEach((select) => {
  select.addEventListener("change", () => select.form.submit());
});

// Tick or untick a task
list.addEventListener("change", async (event) => {
  if (!event.target.classList.contains("task-check")) return;

  const card = event.target.closest(".task-card");
  const result = await bloomPost("/api/tasks.php", {
    action: "toggle",
    id: card.dataset.id,
  });

  if (!result.ok) {
    event.target.checked = !event.target.checked; // undo
    toast(result.error, "error");
    return;
  }
  card.classList.toggle("done", result.status === "completed");

  if (result.status === "pending") {
    toast("Task moved back to pending.");
    return;
  }

  let message =
    result.points > 0
      ? "Task completed. +" + result.points + " points"
      : "Task completed.";
  if (result.next) {
    // A new repeat was created, so reload to show it
    toastAfterReload(message + " Next one is due " + result.next + ".");
  } else {
    toast(message);
  }
});

// Edit and delete buttons
list.addEventListener("click", (event) => {
  const edit = event.target.closest(".task-edit");
  if (edit) {
    openTaskForm(edit.closest(".task-card"));
    return;
  }
  const remove = event.target.closest(".task-delete");
  if (remove) {
    taskToDelete = remove.closest(".task-card");
    deleteDialog.showModal();
  }
});

document.getElementById("confirmDelete").addEventListener("click", async () => {
  const result = await bloomPost("/api/tasks.php", {
    action: "delete",
    id: taskToDelete.dataset.id,
  });
  deleteDialog.close();

  if (!result.ok) {
    toast(result.error, "error");
    return;
  }
  taskToDelete.remove();
  if (list.children.length === 0) {
    toastAfterReload("Task deleted.");
  } else {
    toast("Task deleted.");
  }
});
