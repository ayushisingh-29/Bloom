const root = document.getElementById("analyticsRoot");
const data = JSON.parse(root.dataset.config);

if (window.Chart) {
  const style = getComputedStyle(document.documentElement);
  const text = style.getPropertyValue("--muted").trim();
  const line = style.getPropertyValue("--line").trim();
  const ink = style.getPropertyValue("--text").trim();

  Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
  Chart.defaults.color = text;

  const baseOptions = { responsive: true, maintainAspectRatio: false };
  const count = (value) => ({
    beginAtZero: true,
    ticks: { precision: 0, color: text },
    grid: { color: line },
  });
  const xAxis = {
    ticks: { color: text, maxRotation: 0, autoSkip: true },
    grid: { display: false },
  };

  // Tasks completed and habit check-ins
  const activity = document.getElementById("activityChart");
  if (activity) {
    new Chart(activity, {
      type: "bar",
      data: {
        labels: data.labels,
        datasets: [
          {
            label: "Tasks completed",
            data: data.tasks,
            backgroundColor: "#F4B8CC",
            borderRadius: 6,
            maxBarThickness: 28,
          },
          {
            label: "Habit check-ins",
            data: data.habits,
            backgroundColor: "#B7A4EC",
            borderRadius: 6,
            maxBarThickness: 28,
          },
        ],
      },
      options: {
        ...baseOptions,
        scales: { x: xAxis, y: count() },
        plugins: { legend: { labels: { color: ink } } },
      },
    });
  }

  // Completed, pending, overdue
  const donut = document.getElementById("donutChart");
  if (donut) {
    new Chart(donut, {
      type: "doughnut",
      data: {
        labels: ["Completed", "Pending", "Overdue"],
        datasets: [
          {
            data: data.donut,
            backgroundColor: ["#7CC495", "#7FB0E6", "#E98A8A"],
            borderColor: style.getPropertyValue("--surface").trim(),
            borderWidth: 3,
          },
        ],
      },
      options: {
        ...baseOptions,
        cutout: "62%",
        plugins: { legend: { position: "bottom", labels: { color: ink } } },
      },
    });
  }

  // Focus minutes
  const focus = document.getElementById("focusChart");
  if (focus) {
    new Chart(focus, {
      type: "line",
      data: {
        labels: data.labels,
        datasets: [
          {
            label: "Focus minutes",
            data: data.focus,
            borderColor: "#9B86D9",
            backgroundColor: "rgba(183, 164, 236, .3)",
            fill: true,
            tension: 0.3,
            pointRadius: 3,
            pointBackgroundColor: "#9B86D9",
          },
        ],
      },
      options: {
        ...baseOptions,
        scales: { x: xAxis, y: count() },
        plugins: { legend: { display: false } },
      },
    });
  }

  // Habit completion percentage
  const habit = document.getElementById("habitChart");
  if (habit) {
    new Chart(habit, {
      type: "bar",
      data: {
        labels: data.habitNames,
        datasets: [
          {
            label: "Completion",
            data: data.habitPercents,
            backgroundColor: "#CDE8D5",
            hoverBackgroundColor: "#7CC495",
            borderRadius: 6,
            maxBarThickness: 26,
          },
        ],
      },
      options: {
        ...baseOptions,
        indexAxis: "y",
        scales: {
          x: {
            min: 0,
            max: 100,
            ticks: { color: text, callback: (v) => v + "%" },
            grid: { color: line },
          },
          y: { ticks: { color: ink }, grid: { display: false } },
        },
        plugins: {
          legend: { display: false },
          tooltip: { callbacks: { label: (item) => item.parsed.x + "%" } },
        },
      },
    });
  }
}
