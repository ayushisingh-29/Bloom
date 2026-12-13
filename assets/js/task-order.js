// Drag and drop ordering (only active in "My order" without filters)
const orderList = document.getElementById("taskList");

if (orderList && orderList.dataset.sortable === "1" && window.Sortable) {
  new Sortable(orderList, {
    handle: ".drag-handle",
    animation: 150,
    ghostClass: "dragging",
    onEnd: async () => {
      const ids = [...orderList.querySelectorAll(".task-card")].map(
        (card) => card.dataset.id,
      );
      const result = await bloomPost("/api/task-order.php", {
        ids: ids.join(","),
      });
      if (result.ok) {
        toast("Order saved.");
      } else {
        toast(
          result.error + " Refresh the page to see the saved order.",
          "error",
        );
      }
    },
  });
}
