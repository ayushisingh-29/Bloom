const entryDialog = document.getElementById("entryDialog");
const deleteDialog = document.getElementById("deleteDialog");
const entryForm = document.getElementById("entryForm");
let entryToDelete = null;

document.querySelectorAll("[data-close]").forEach((button) => {
  button.addEventListener("click", () => button.closest("dialog").close());
});

// Open the form: "source" is any element carrying data-id, data-mood, data-content and data-label
function openEntryForm(source) {
  entryForm.reset();
  const editing = source.dataset.id !== "";
  entryForm.elements.id.value = source.dataset.id;
  entryForm.elements.content.value = source.dataset.content;
  if (source.dataset.mood) {
    entryForm.elements.mood.value = source.dataset.mood;
  }
  document.getElementById("entryDialogTitle").textContent =
    (editing ? "Edit entry: " : "New entry: ") + source.dataset.label;
  entryDialog.showModal();
}

document.querySelector(".journal-write").addEventListener("click", (event) => {
  openEntryForm(event.currentTarget);
});

entryForm.addEventListener("submit", async (event) => {
  event.preventDefault();
  const data = Object.fromEntries(new FormData(entryForm));
  const editing = data.id !== "";
  const result = await bloomPost("/api/journal.php", {
    ...data,
    action: "save",
  });

  if (result.ok) {
    toastAfterReload(editing ? "Entry updated." : "Entry saved.");
  } else {
    toast(result.error, "error");
  }
});

document.getElementById("entryList").addEventListener("click", (event) => {
  const entry = event.target.closest(".entry");
  if (!entry) return;

  if (event.target.closest(".entry-edit")) {
    openEntryForm(entry);
  } else if (event.target.closest(".entry-delete")) {
    entryToDelete = entry;
    deleteDialog.showModal();
  }
});

document.getElementById("confirmDelete").addEventListener("click", async () => {
  const result = await bloomPost("/api/journal.php", {
    action: "delete",
    id: entryToDelete.dataset.id,
  });
  deleteDialog.close();

  if (result.ok) {
    toastAfterReload("Entry deleted.");
  } else {
    toast(result.error, "error");
  }
});
