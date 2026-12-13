document.getElementById("markAll")?.addEventListener("click", async () => {
  const result = await bloomPost("/api/notifications.php", {
    action: "read_all",
  });
  if (result.ok) {
    toastAfterReload("All notifications marked as read.");
  } else {
    toast(result.error, "error");
  }
});

document
  .getElementById("noteList")
  ?.addEventListener("click", async (event) => {
    const button = event.target.closest(".mark-read");
    if (!button) return;

    const result = await bloomPost("/api/notifications.php", {
      action: "read",
      id: button.closest(".note").dataset.id,
    });
    if (result.ok) {
      toastAfterReload("Marked as read.");
    } else {
      toast(result.error, "error");
    }
  });
