const root = document.getElementById("focusRoot");
const config = JSON.parse(root.dataset.config);
const LABELS = {
  focus: "Focus",
  short_break: "Short break",
  long_break: "Long break",
};
const CIRCLE = 2 * Math.PI * 90;
const BASE_TITLE = document.title;

const el = (id) => document.getElementById(id);
const ring = el("ringProgress");
ring.style.strokeDasharray = CIRCLE;

let mode = "focus";
let session = null; // { id, type, status, total, task }
let endAt = 0; // when a running session ends (browser clock, in ms)
let pausedLeft = 0; // seconds left in a paused session
let completing = false;
let audio = null;

// ---- State from the server -------------------------------------------------
function applyState(state) {
  session = null;
  if (state) {
    session = {
      id: state.id,
      type: state.type,
      status: state.status,
      total: state.minutes * 60,
      task: state.task,
    };
    mode = state.type;
    if (state.status === "running") {
      endAt = Date.now() + state.remaining * 1000;
    } else {
      pausedLeft = state.remaining;
    }
  }
  render();
}

function secondsLeft() {
  if (!session) return config.minutes[mode] * 60;
  if (session.status === "paused") return pausedLeft;
  return Math.max(0, Math.ceil((endAt - Date.now()) / 1000)); // always from timestamps
}

// ---- Drawing the screen ----------------------------------------------------
function render() {
  const left = secondsLeft();
  const total = session ? session.total : config.minutes[mode] * 60;
  const text =
    String(Math.floor(left / 60)).padStart(2, "0") +
    ":" +
    String(left % 60).padStart(2, "0");

  el("timeText").textContent = text;
  el("modeLabel").textContent =
    LABELS[mode] + (session && session.status === "paused" ? " (paused)" : "");
  ring.style.strokeDashoffset = CIRCLE * (1 - left / total);

  const idle = !session;
  el("startBtn").hidden = !idle;
  el("pauseBtn").hidden = !(session && session.status === "running");
  el("resumeBtn").hidden = !(session && session.status === "paused");
  el("resetBtn").hidden = idle;

  document.querySelectorAll(".mode-tab").forEach((tab) => {
    tab.classList.toggle("active", tab.dataset.mode === mode);
    tab.disabled = !idle;
  });
  el("taskField").hidden = !(idle && mode === "focus");
  el("taskSelect").disabled = !idle;

  const note = el("currentTask");
  note.hidden = !(session && session.task);
  note.textContent =
    session && session.task ? "Working on: " + session.task : "";

  document.title = session
    ? text + " " + LABELS[mode] + " - Bloom"
    : BASE_TITLE;
  updateSoundStatus();

  if (session && session.status === "running" && left === 0) {
    complete();
  }
}

function updateStats(stats) {
  el("statSessions").textContent = stats.sessions_today;
  el("statToday").textContent = stats.minutes_today;
  el("statTotal").textContent = stats.minutes_total;
}

// ---- Sound -----------------------------------------------------------------
const soundBox = el("soundBox");
try {
  soundBox.checked = localStorage.getItem("bloom-sound") !== "0";
} catch (error) {}
soundBox.addEventListener("change", () => {
  try {
    localStorage.setItem("bloom-sound", soundBox.checked ? "1" : "0");
  } catch (error) {}
});

// Browsers only allow sound after a click or key press on the page,
// so any click or key press unlocks it (this also covers a refresh mid-session)
function prepareAudio() {
  try {
    audio = audio || new (window.AudioContext || window.webkitAudioContext)();
    if (audio.state !== "running") audio.resume();
  } catch (error) {}
}
document.addEventListener("pointerdown", prepareAudio);
document.addEventListener("keydown", prepareAudio);

function soundReady() {
  return !!audio && audio.state === "running";
}

function updateSoundStatus() {
  const status = el("soundStatus");
  if (!soundBox.checked) {
    status.textContent = "Sound is off.";
  } else if (soundReady()) {
    status.textContent = "Sound is ready.";
  } else {
    status.textContent = "Click anywhere on this page once to enable sound.";
  }
}

function playBeep(force = false) {
  if ((!soundBox.checked && !force) || !soundReady()) return false;

  [0, 0.4].forEach((delay) => {
    const start = audio.currentTime + delay;
    const tone = audio.createOscillator();
    const volume = audio.createGain();
    tone.frequency.value = 880;
    volume.gain.setValueAtTime(0.2, start);
    volume.gain.exponentialRampToValueAtTime(0.001, start + 0.3);
    tone.connect(volume);
    volume.connect(audio.destination);
    tone.start(start);
    tone.stop(start + 0.3);
  });
  return true;
}

el("testSound").addEventListener("click", async () => {
  prepareAudio();
  try {
    await audio.resume();
  } catch (error) {}
  if (!playBeep(true)) {
    toast(
      "Your browser is blocking sound. Click the page and try again.",
      "error",
    );
  }
});

// ---- Talking to the server -------------------------------------------------
async function complete() {
  if (completing || !session) return;
  completing = true;

  const finished = session.type;
  const result = await bloomPost("/api/focus.php", {
    action: "complete",
    id: session.id,
  });

  if (result.ok) {
    updateStats(result.stats);
    mode = finished === "focus" ? "short_break" : "focus"; // suggest what comes next
    applyState(null);
    const played = playBeep();
    let message =
      finished === "focus"
        ? result.points > 0
          ? "Focus session complete. +" + result.points + " points"
          : "Focus session complete."
        : "Break finished.";
    if (soundBox.checked && !played) {
      message += " (Sound was blocked. Click the page once next time.)";
    }
    toast(message);
  } else if (result.remaining !== undefined) {
    endAt = Date.now() + Math.max(result.remaining, 1) * 1000; // the server says: not yet
  } else {
    toast(result.error, "error");
    if (result.state !== undefined) applyState(result.state);
  }
  completing = false;
}

async function send(action, extra = {}) {
  const result = await bloomPost("/api/focus.php", { action, ...extra });
  if (result.ok) {
    applyState(result.state);
  } else {
    toast(result.error, "error");
    if (result.state !== undefined) applyState(result.state);
  }
  return result;
}

// ---- Buttons ---------------------------------------------------------------
el("startBtn").addEventListener("click", () => {
  prepareAudio();
  send("start", { type: mode, task_id: el("taskSelect").value });
});
el("pauseBtn").addEventListener("click", () =>
  send("pause", { id: session.id }),
);
el("resumeBtn").addEventListener("click", () =>
  send("resume", { id: session.id }),
);
el("resetBtn").addEventListener("click", async () => {
  if (!window.confirm("Reset this session? It will not count.")) return;
  const result = await bloomPost("/api/focus.php", {
    action: "cancel",
    id: session.id,
  });
  if (result.ok) {
    applyState(null);
    toast("Session reset.");
  } else {
    toast(result.error, "error");
  }
});

document.querySelectorAll(".mode-tab").forEach((tab) => {
  tab.addEventListener("click", () => {
    if (session) return;
    mode = tab.dataset.mode;
    render();
  });
});

// ---- Start up ----------------------------------------------------------------
updateStats(config.stats);
applyState(config.state);
setInterval(render, 250); // redraws from timestamps
document.addEventListener("visibilitychange", render); // catches up when you return to the tab
