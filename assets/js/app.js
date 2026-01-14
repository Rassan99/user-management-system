function apiFetch(action, data = {}) {
  const form = new FormData();
  data.action = action;
  if (typeof window !== "undefined" && window.CSRF_TOKEN) {
    data._csrf = window.CSRF_TOKEN;
  }
  for (const k in data) {
    if (data[k] !== undefined && data[k] !== null) form.append(k, data[k]);
  }
  return fetch("api.php", {
    method: "POST",
    body: form,
    credentials: "include",
  }).then((r) => r.json());
}

function apiLogin(creds) {
  return apiFetch("login", {
    username: creds.username,
    password: creds.password,
  });
}

function apiGetCurrentUser() {
  return apiFetch("get_current_user");
}
function apiGetUsers() {
  return apiFetch("get_users");
}
function apiAddUser(data) {
  return apiFetch("add_user", data);
}
function apiEditUser(id, data) {
  data.id = id;
  return apiFetch("edit_user", data);
}
function apiDeleteUser(id) {
  return apiFetch("delete_user", { id });
}
function apiGetLogs() {
  return apiFetch("get_logs");
}
