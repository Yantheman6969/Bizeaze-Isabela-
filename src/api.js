const API_BASE = window.location.pathname.startsWith("/bizease")
  ? "/bizease/api/"
  : "/api/";

async function request(action, options = {}) {
  const response = await fetch(`${API_BASE}?action=${action}`, options);
  const payload = await response.json();
  if (!response.ok || payload.ok === false) {
    throw new Error(payload.message || "API request failed");
  }
  return payload;
}

export function getDashboard(role) {
  return request(`dashboard&role=${encodeURIComponent(role)}`);
}

export function getApplications(role) {
  return request(`applications&role=${encodeURIComponent(role)}`);
}

export function login(username, password) {
  return request("login", {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify({ username, password }),
  });
}
