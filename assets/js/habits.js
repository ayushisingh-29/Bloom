const habitDialog = document.getElementById("habitDialog");
const deleteDialog = document.getElementById("deleteDialog");
const habitForm = document.getElementById("habitForm");
const grid = document.getElementById("habitGrid");
let habitToDelete = null;

document.querySelectorAll("[data-close]").forEach((button) => {
  button.addEventListener("click", () => button.closest("dialog").close());
});

// Open the form empty (new) or filled in (edit)
function openHabitForm(card) {
  habitForm.reset();
  habitForm.elements.id.value = card ? card.dataset.id : "";
  document.getElementById("habitDialogTitle").textContent = card
    ? "Edit habit"
    : "New habit";

  if (card) {
    habitForm.elements.name.value = card.dataset.name;
    habitForm.elements.icon.value = card.dataset.icon;
    habitForm.elements.color.value = card.dataset.color;
  }
  habitDialog.showModal();
}

document
  .getElementById("addHabit")
  .addEventListener("click", () => openHabitForm(null));

habitForm.addEventListener("submit", async (event) => {
  event.preventDefault();
  const data = Object.fromEntries(new FormData(habitForm));
  const editing = data.id !== "";
  const result = await bloomPost("/api/habits.php", {
    ...data,
    action: editing ? "edit" : "add",
  });

  if (result.ok) {
    toastAfterReload(editing ? "Habit updated." : "Habit added.");
  } else {
    toast(result.error, "error");
  }
});

grid.addEventListener("click", async (event) => {
  const card = event.target.closest(".habit-card");
  if (!card) return;

  if (event.target.closest(".habit-edit")) {
    openHabitForm(card);
  } else if (event.target.closest(".habit-delete")) {
    habitToDelete = card;
    deleteDialog.showModal();
  } else if (event.target.closest(".habit-done")) {
    const result = await bloomPost("/api/habits.php", {
      action: "complete",
      id: card.dataset.id,
    });
    if (result.ok) {
      toastAfterReload(
        result.points > 0
          ? "Habit done. +" + result.points + " points"
          : "Habit done.",
      );
    } else {
      toast(result.error, "error");
    }
  } else if (event.target.closest(".habit-undo")) {
    const result = await bloomPost("/api/habits.php", {
      action: "undo",
      id: card.dataset.id,
    });
    if (result.ok) {
      toastAfterReload("Habit moved back to pending.");
    } else {
      toast(result.error, "error");
    }
  }
});

document.getElementById("confirmDelete").addEventListener("click", async () => {
  const result = await bloomPost("/api/habits.php", {
    action: "delete",
    id: habitToDelete.dataset.id,
  });
  deleteDialog.close();

  if (result.ok) {
    toastAfterReload("Habit deleted.");
  } else {
    toast(result.error, "error");
  }
});
