// Quick add: a new task due today
document
  .getElementById("quickAdd")
  .addEventListener("submit", async (event) => {
    event.preventDefault();
    const data = Object.fromEntries(new FormData(event.target));
    const today = new Date();
    const pad = (n) => String(n).padStart(2, "0");
    // The server checks the date format only, so use the browser's local date for "today"
    const due =
      today.getFullYear() +
      "-" +
      pad(today.getMonth() + 1) +
      "-" +
      pad(today.getDate());

    const result = await bloomPost("/api/tasks.php", {
      action: "add",
      title: data.title,
      priority: data.priority,
      due_date: due,
      recurrence: "none",
    });
    if (result.ok) {
      toastAfterReload("Task added for today.");
    } else {
      toast(result.error, "error");
    }
  });

// Tick or untick a task
document
  .getElementById("todayList")
  .addEventListener("change", async (event) => {
    if (!event.target.classList.contains("task-check")) return;

    const row = event.target.closest(".row-task");
    const result = await bloomPost("/api/tasks.php", {
      action: "toggle",
      id: row.dataset.id,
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
    toastAfterReload(message); // reload so every number on the page stays correct
  });

// Weekly chart, coloured from the current theme
const canvas = document.getElementById("weekChart");
if (canvas && window.Chart) {
  const style = getComputedStyle(document.documentElement);
  const text = style.getPropertyValue("--muted").trim();
  const line = style.getPropertyValue("--line").trim();

  new Chart(canvas, {
    type: "bar",
    data: {
      labels: JSON.parse(canvas.dataset.labels),
      datasets: [
        {
          label: "Tasks completed",
          data: JSON.parse(canvas.dataset.values),
          backgroundColor: "#F4B8CC",
          hoverBackgroundColor: "#E58FB0",
          borderRadius: 8,
          maxBarThickness: 38,
        },
      ],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      scales: {
        x: { ticks: { color: text }, grid: { display: false } },
        y: {
          beginAtZero: true,
          ticks: { color: text, precision: 0 },
          grid: { color: line },
        },
      },
    },
  });
}
