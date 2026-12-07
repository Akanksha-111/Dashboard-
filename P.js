const syncTime = document.getElementById("syncTime");
const queueCount = document.getElementById("queueCount");
const loginScreen = document.getElementById("loginScreen");
const loginForm = document.getElementById("loginForm");
const loginError = document.getElementById("loginError");
const userPassword = document.getElementById("userPassword");
const passwordToggle = document.getElementById("passwordToggle");
const dashboard = document.querySelector(".control-screen");
const roleBadge = document.getElementById("roleBadge");
const logoutBtn = document.getElementById("logoutBtn");
const exportBtn = document.getElementById("exportBtn");

const roles = {
 //  operator: "operator123",
 //  supervisor: "supervisor123",
 //  administrator: "administrator123",
  viewer: "viewer123"
};


   const API_URL = 'get_data.php';
const truckStates = new Map();

async function refresh() {
  try {
    const r = await fetch(`${API_URL}?t=${Date.now()}`, { cache: "no-store" });
    if (!r.ok) throw new Error(`HTTP ${r.status}`);
    const d = await r.json();

    document.getElementById('counterBody').innerHTML = d.counters.map(c =>
      `<tr><th scope="row">${c.no}</th><td>${c.reading}</td><td>${c.totalizer}</td><td>${c.target}</td></tr>`
    ).join('');

    const statusRail = document.querySelector('.status-rail');
    statusRail.style.setProperty("--status-row-count", d.counters.length);
    statusRail.replaceChildren(...d.counters.map(c => {
      const status = document.createElement('span');
      status.textContent = c.status;
      return status;
    }));

    document.getElementById('truckBody').innerHTML = d.trucks.map(t => {
      const state = truckStates.get(t.truck) || "idle";
      const isRunning = state === "running";
      const isClosed = state === "closed";
      return `<tr data-truck="${t.truck}"><td>${t.truck}</td><td>${t.token}</td><td><button class="action-btn start${isRunning ? " active" : ""}" type="button">${isRunning ? "RUNNING" : "START"}</button></td><td><button class="action-btn end${isClosed ? " active" : ""}" type="button">${isClosed ? "CLOSED" : "END"}</button></td></tr>`;
    }).join('');

    queueCount.textContent = `${d.trucks.length.toString().padStart(2, "0")} waiting`;
    syncTime.textContent = new Date().toLocaleTimeString([], { hour12: false });

  } catch (e) {
    console.error('Could not load data:', e);
  }
}

refresh();
setInterval(refresh, 3000);


function showDashboard(role) {
  if (loginScreen) loginScreen.style.display = "none";
  dashboard.classList.add("is-visible");
  dashboard.classList.toggle("viewer-mode", role === "viewer");
  roleBadge.textContent = role;
}

if (loginForm && loginScreen) {
  passwordToggle.addEventListener("click", () => {
    const isVisible = userPassword.type === "text";
    userPassword.type = isVisible ? "password" : "text";
    passwordToggle.setAttribute("aria-label", isVisible ? "Show password" : "Hide password");
    passwordToggle.setAttribute("aria-pressed", String(!isVisible));
  });

  loginForm.addEventListener("submit", (event) => {
    event.preventDefault();
    const role = document.getElementById("userRole").value;
    const password = userPassword.value;

    if (roles[role] !== password) {
      loginError.textContent = "Incorrect password for the selected role.";
      return;
    }

    loginError.textContent = "";
    showDashboard(role);
  });

  logoutBtn.addEventListener("click", () => {
    dashboard.classList.remove("is-visible", "viewer-mode");
    loginScreen.style.display = "grid";
    loginForm.reset();
    userPassword.type = "password";
    passwordToggle.setAttribute("aria-label", "Show password");
    passwordToggle.setAttribute("aria-pressed", "false");
    loginError.textContent = "";
  });
} else {
  showDashboard("operator");
}

function updateClock() {
  syncTime.textContent = new Date().toLocaleTimeString([], { hour12: false });
}

function exportExcel() {
  const counterRows = [...document.querySelectorAll(".counter-table tbody tr")].map((row) =>
    [...row.cells].map((cell) => cell.textContent.trim())
  );
  const statusRows = [...document.querySelectorAll(".status-rail span")].map((status) => status.textContent.trim());
  const truckRows = [...document.querySelectorAll(".truck-table tbody tr")].map((row) => [
    ...[...row.cells].slice(0, 2).map((cell) => cell.textContent.trim()),
    ...[...row.querySelectorAll("button")].map((button) => button.textContent.trim())
  ]);
  const rowCount = Math.max(counterRows.length, statusRows.length, truckRows.length);
  const escapeCell = (value) => String(value ?? "").replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;");
  const cell = (value, className = "") => `<td class="${className}">${escapeCell(value)}</td>`;
  const bodyRows = Array.from({ length: rowCount }, (_, index) => {
    const counter = counterRows[index] || ["", "", "", ""];
    const truck = truckRows[index] || ["", "", "", ""];
    return `<tr>${cell(counter[0], "counter-name")}${cell(counter[1], "number")}${cell(counter[2], "number")}${cell(counter[3], "target")}${cell(statusRows[index], "status")}${cell(truck[0], "truck-name")}${cell(truck[1], "token")}${cell(truck[2], "action")}${cell(truck[3], "action")}</tr>`;
  }).join("");
  const report = `<!DOCTYPE html><html><head><meta charset="UTF-8"><style>body{margin:0;background:#fff;color:#102735;font-family:Calibri,Arial,sans-serif}table{width:1070px;table-layout:fixed;border-collapse:collapse}col.counter-name{width:105px}col.counter-reading{width:150px}col.totalizer{width:140px}col.target{width:140px}col.status{width:36px}col.truck-name{width:210px}col.token{width:140px}col.action{width:75px}th,td{height:41px;padding:7px 10px;border:1px solid #a8bdc1;white-space:nowrap;overflow:hidden;font-size:12px}thead th{height:43px;background:#d5e0d4;color:#233b46;text-align:center;font-weight:bold}thead .section-heading{height:42px;background:#cfddcf;text-align:left;font-size:15px}thead .section-heading.right{text-align:left}.counter-name,.truck-name{text-align:center}.counter-name{color:#31816b;font-weight:bold}.number,.target,.token{text-align:right}.target,.token{color:#96513f}.status{padding:0;background:#f6e5a6;color:#9f4439;text-align:center;font-weight:bold}.action{text-align:center;color:#667276;font-size:9px}tbody tr:nth-child(even){background:#d5e5d8}</style></head><body><table><colgroup><col class="counter-name"><col class="counter-reading"><col class="totalizer"><col class="target"><col class="status"><col class="truck-name"><col class="token"><col class="action"><col class="action"></colgroup><thead><tr><th class="section-heading" colspan="4">Counter readings</th><th class="section-heading"></th><th class="section-heading right" colspan="4">Truck queue</th></tr><tr><th>Counter No.</th><th>Counter Reading</th><th>Totalizer</th><th>Target</th><th></th><th>Truck No.</th><th>Token</th><th>Start</th><th>End</th></tr></thead><tbody>${bodyRows}</tbody></table></body></html>`;
  const blob = new Blob([report], { type: "application/vnd.ms-excel" });
  const link = document.createElement("a");
  link.href = URL.createObjectURL(blob);
  link.download = `loaders-dashboard-${new Date().toISOString().slice(0, 10)}.xls`;
  link.click();
  URL.revokeObjectURL(link.href);
}

exportBtn.addEventListener("click", exportExcel);

document.getElementById("truckBody").addEventListener("click", (event) => {
  const button = event.target.closest(".action-btn");
  if (!button) return;

  const row = button.closest("tr");
  const startButton = row.querySelector(".start");
  const endButton = row.querySelector(".end");

  if (button.classList.contains("start")) {
    truckStates.set(row.dataset.truck, "running");
    startButton.classList.add("active");
    startButton.textContent = "RUNNING";
    return;
  }

  if (truckStates.get(row.dataset.truck) === "running") {
    truckStates.set(row.dataset.truck, "closed");
    startButton.classList.remove("active");
    startButton.textContent = "START";
    endButton.classList.add("active");
    endButton.textContent = "CLOSED";
  }
});

queueCount.textContent = `${document.querySelectorAll(".truck-table tbody tr").length.toString().padStart(2, "0")} waiting`;
updateClock();
setInterval(updateClock, 1000);
