const dialog = document.getElementById("addDialog");
const form = document.getElementById("calendarForm");

document.querySelectorAll("[data-close]").forEach((button) => {
  button.addEventListener("click", () => button.closest("dialog").close());
});

// Any button with data-add-date opens the form for that date
document.querySelectorAll("[data-add-date]").forEach((button) => {
  button.addEventListener("click", () => {
    form.reset();
    form.elements.due_date.value = button.dataset.addDate;
    document.getElementById("calendarDialogTitle").textContent =
      "New task for " + button.dataset.addLabel;
    dialog.showModal();
  });
});

form.addEventListener("submit", async (event) => {
  event.preventDefault();
  const data = Object.fromEntries(new FormData(form));
  const result = await bloomPost("/api/tasks.php", {
    ...data,
    action: "add",
    recurrence: "none",
  });

  if (result.ok) {
    toastAfterReload("Task added.");
  } else {
    toast(result.error, "error");
  }
});

// Tick or untick a task in any view
document.querySelector(".content").addEventListener("change", async (event) => {
  if (!event.target.classList.contains("task-check")) return;

  const item = event.target.closest(".day-task");
  const result = await bloomPost("/api/tasks.php", {
    action: "toggle",
    id: item.dataset.id,
  });

  if (!result.ok) {
    event.target.checked = !event.target.checked; // undo
    toast(result.error, "error");
    return;
  }
  let message =
    result.status === "completed"
      ? result.points > 0
        ? "Task completed. +" + result.points + " points"
        : "Task completed."
      : "Task moved back to pending.";
  if (result.next) {
    message += " Next one is due " + result.next + ".";
  }
  toastAfterReload(message); // reload so everything stays correct
});
