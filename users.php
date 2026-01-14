<?php
if (PHP_VERSION_ID >= 70300) {
  session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'domain' => $_SERVER['HTTP_HOST'] ?? '',
    'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    'httponly' => true,
    'samesite' => 'Lax',
  ]);
} else {
  session_set_cookie_params(0, '/', $_SERVER['HTTP_HOST'] ?? '', (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'), true);
}
session_start();
if (!isset($_SESSION['user_id'])) {
  header('Location: index.php');
  exit;
}
if (empty($_SESSION['csrf_token'])) {
  try { $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); } catch (Exception $e) { $_SESSION['csrf_token'] = bin2hex(openssl_random_pseudo_bytes(32)); }
}
$user_id = $_SESSION['user_id'];
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Users - User Management</title>
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
  <div class="topbar">
    <div>Logged in as: <strong id="currentUser">...</strong></div>
    <div><a href="logout.php">Logout</a></div>
  </div>
  <div class="container">
    <h1>Users</h1>
    <div class="controls">
      <button id="btnAdd">Add New User</button>
      <button id="btnRefresh">Refresh</button>
      <button id="btnShowLogs">Show Logs</button>
    </div>
    <div id="userCount" style="margin-bottom:8px; color:#333;">Users: 0</div>
    <div id="message" class="message"></div>

    <div id="usersView">
      <table id="usersTable">
        <thead>
          <tr><th>ID</th><th>Username</th><th>Name</th><th>Age</th><th>Email</th><th>Actions</th></tr>
        </thead>
        <tbody></tbody>
      </table>
    </div>
    
    <div id="userModal" class="modal" style="display:none;">
      <div class="modal-content" role="dialog" aria-modal="true" aria-hidden="true">
        <h3 id="modalTitle">Add User</h3>
        <form id="userForm">
          <input type="hidden" name="id" id="userId">
          <label for="userName">Name</label>
          <input type="text" id="userName" name="name" required autocomplete="name">
          <label for="userAge">Age</label>
          <input type="number" id="userAge" name="age" min="0" inputmode="numeric">
          <label for="userEmail">Email</label>
          <input type="email" id="userEmail" name="email" autocomplete="email">
          <div class="modal-actions">
            <button type="submit" id="userSave" class="btn btn-primary">Save</button>
            <button type="button" id="userCancel" class="btn btn-secondary">Cancel</button>
          </div>
          <div id="userFormMessage" style="margin-top:8px;color:red;"></div>
        </form>
      </div>
    </div>

    <div id="confirmModal" class="modal" style="display:none;">
      <div class="modal-content" role="dialog" aria-modal="true" aria-hidden="true">
        <h3>Confirm Delete</h3>
        <p>Are you sure you want to delete user <strong id="confirmName">...</strong>?</p>
        <div class="modal-actions">
          <button id="confirmDelete" class="btn btn-danger">Delete</button>
          <button id="confirmCancel" class="btn btn-secondary">Cancel</button>
        </div>
      </div>
    </div>

    <div id="logsView" style="display:none; margin-top:20px;">
      <h2>Logs</h2>
      <table id="logsTable">
        <thead>
          <tr><th>ID</th><th>Actor</th><th>Action</th><th>Target</th><th>Details</th><th>When</th></tr>
        </thead>
        <tbody></tbody>
      </table>
    </div>

  </div>
    <script>window.CSRF_TOKEN = <?php echo json_encode($_SESSION['csrf_token']); ?>;</script>
  <script src="assets/js/app.js"></script>
  <script>
    let userTableEventsBound = false;

    let _pendingDeleteId = null;
    function openConfirmDelete(id, name) {
      _pendingDeleteId = id;
      const nameEl = document.getElementById('confirmName'); if (nameEl) nameEl.textContent = name || id;
      const modal = document.getElementById('confirmModal'); if (modal) {
        modal.style.display = 'flex';
        modal.setAttribute('aria-hidden', 'false');
        try { document.getElementById('confirmDelete').focus(); } catch (e) {}
        trapFocus(modal);
      }
    }
    function closeConfirmDelete() {
      const modal = document.getElementById('confirmModal'); if (modal) {
        modal.style.display = 'none';
        modal.setAttribute('aria-hidden', 'true');
        releaseFocusTrap(modal);
      }
      _pendingDeleteId = null;
    }
    (function attachConfirmHandlers(){
      try {
        const cancel = document.getElementById('confirmCancel');
        const del = document.getElementById('confirmDelete');
        const modal = document.getElementById('confirmModal');
        if (cancel) cancel.addEventListener('click', () => closeConfirmDelete());
        if (del) del.addEventListener('click', function() {
          if (!_pendingDeleteId) return closeConfirmDelete();
          apiDeleteUser(_pendingDeleteId).then(r => {
            showMessage(r.message, r.success);
            if (r.success) loadUsers();
            closeConfirmDelete();
          }).catch(() => { showMessage('Network error', false); closeConfirmDelete(); });
        });
        if (modal) modal.addEventListener('click', function(e) { if (e.target === this) closeConfirmDelete(); });
      } catch (e) { }
    })();

    document.addEventListener('DOMContentLoaded', () => {
      loadCurrentUser();
      loadUsers();

      document.getElementById('btnAdd').addEventListener('click', () => {
        openUserModal('add');
      });

      document.getElementById('btnRefresh').addEventListener('click', loadUsers);
      const btnShowLogs = document.getElementById('btnShowLogs');
      btnShowLogs.textContent = 'Show Logs';
      btnShowLogs.addEventListener('click', () => {
        const logsView = document.getElementById('logsView');
        const isHidden = logsView.style.display === 'none' || logsView.style.display === '';
        logsView.style.display = isHidden ? 'block' : 'none';
        btnShowLogs.textContent = isHidden ? 'Hide Logs' : 'Show Logs';
        if (isHidden) loadLogs();
      });

  document.getElementById('userCancel').addEventListener('click', () => closeUserModal());
      document.getElementById('userForm').addEventListener('submit', function(e) {
        e.preventDefault();
        const id = document.getElementById('userId').value;
        const name = document.getElementById('userName').value.trim();
        const age = document.getElementById('userAge').value;
        const email = document.getElementById('userEmail').value.trim();
        const msgEl = document.getElementById('userFormMessage');
        msgEl.textContent = '';
        if (!name) { msgEl.textContent = 'Name is required'; return; }
        if (age) {
          const n = Number(age);
          if (!Number.isInteger(n) || n < 0) { msgEl.textContent = 'Age must be a non-negative integer'; return; }
        }
        if (email && !/^\S+@\S+\.\S+$/.test(email)) { msgEl.textContent = 'Email is invalid'; return; }

        if (id) {
          apiEditUser(id, { name, age, email }).then(r => {
            showMessage(r.message, r.success);
            if (r.success) { closeUserModal(); loadUsers(); }
            else msgEl.textContent = r.message || 'Error';
          }).catch(() => msgEl.textContent = 'Network error');
        } else {
          apiAddUser({ name, age, email }).then(r => {
            showMessage(r.message, r.success);
            if (r.success) { closeUserModal(); loadUsers(); }
            else msgEl.textContent = r.message || 'Error';
          }).catch(() => msgEl.textContent = 'Network error');
        }
      });
      document.getElementById('userModal').addEventListener('click', function(e) {
        if (e.target === this) closeUserModal();
      });
      let _pendingDeleteId = null;
      function openConfirmDelete(id, name) {
        _pendingDeleteId = id;
        document.getElementById('confirmName').textContent = name || id;
        const modal = document.getElementById('confirmModal');
        modal.style.display = 'flex';
        modal.setAttribute('aria-hidden', 'false');
        try { document.getElementById('confirmDelete').focus(); } catch (e) {}
        trapFocus(modal);
      }
      function closeConfirmDelete() {
        const modal = document.getElementById('confirmModal');
        modal.style.display = 'none';
        modal.setAttribute('aria-hidden', 'true');
        releaseFocusTrap(modal);
        _pendingDeleteId = null;
      }
      
      document.addEventListener('keydown', function onKey(e) {
        if (e.key === 'Escape') {
          const modal = document.getElementById('userModal');
          if (modal && modal.style.display === 'flex') closeUserModal();
        }
      });
    });

    function loadUsers() {
      apiGetUsers().then(r => {
        if (!r.success) {
          showMessage(r.message, false);
          return;
        }
  const tbody = document.querySelector('#usersTable tbody');
  tbody.innerHTML = '';
  const countEl = document.getElementById('userCount');
  if (countEl) countEl.textContent = 'Users: ' + (Array.isArray(r.data) ? r.data.length : 0);
  
        r.data.forEach(u => {
          const tr = document.createElement('tr');
          tr.innerHTML = `<td>${u.id}</td><td>${escapeHtml(u.username||'')}</td><td>${escapeHtml(u.name)}</td><td>${escapeHtml(u.age||'')}</td><td>${escapeHtml(u.email||'')}</td><td>
              <button class="edit btn btn-secondary" data-id="${u.id}">Edit</button>
              <button class="delete btn btn-danger" data-id="${u.id}">Delete</button>
          </td>`;
          tbody.appendChild(tr);
        });

        if (!userTableEventsBound) {
          const table = document.getElementById('usersTable');
          table.querySelector('tbody').addEventListener('click', function(e) {
          const btn = e.target.closest('button');
          if (!btn) return;
          const id = btn.dataset.id;
          if (btn.classList.contains('edit')) {
            const row = btn.closest('tr');
            const name = row.children[2].textContent;
            const age = row.children[3].textContent;
            const email = row.children[4].textContent;
            openUserModal('edit', { id, name, age, email });
          } else if (btn.classList.contains('delete')) {
            const row = btn.closest('tr');
            const name = row.children[2].textContent || row.children[1].textContent || '';
            openConfirmDelete(id, name);
          }
        });
          userTableEventsBound = true;
        }
      }).catch(err => {
        console.error('get_users failed', err);
        showMessage('Failed to fetch users', false);
      });
    }

    function loadLogs() {
      apiGetLogs().then(r => {
        if (!r.success) return showMessage(r.message, false);
        const tbody = document.querySelector('#logsTable tbody');
        tbody.innerHTML = '';
        r.data.forEach(l => {
          const tr = document.createElement('tr');
          tr.innerHTML = `<td>${l.id}</td><td>${escapeHtml(l.actor||'')}</td><td>${escapeHtml(l.action)}</td><td>${escapeHtml(l.target||'')}</td><td>${escapeHtml(l.details||'')}</td><td>${l.created_at}</td>`;
          tbody.appendChild(tr);
        });
      });
    }

    function loadCurrentUser() {
      apiGetCurrentUser().then(r => {
        if (r.success) document.getElementById('currentUser').textContent = r.data.username + ' (' + r.data.name + ')';
      });
    }

    function openUserModal(mode, user) {
      const modal = document.getElementById('userModal');
      const title = document.getElementById('modalTitle');
      document.getElementById('userFormMessage').textContent = '';
      if (mode === 'edit' && user) {
        title.textContent = 'Edit User';
        document.getElementById('userId').value = user.id;
        document.getElementById('userName').value = user.name || '';
        document.getElementById('userAge').value = user.age || '';
        document.getElementById('userEmail').value = user.email || '';
      } else {
        title.textContent = 'Add User';
        document.getElementById('userId').value = '';
        document.getElementById('userName').value = '';
        document.getElementById('userAge').value = '';
        document.getElementById('userEmail').value = '';
      }
  modal.style.display = 'flex';
      modal.setAttribute('aria-hidden', 'false');
      modal._prevFocus = document.activeElement;
      const first = document.getElementById('userName');
      if (first) first.focus();
      trapFocus(modal);
    }

    function closeUserModal() {
      const modal = document.getElementById('userModal');
      modal.style.display = 'none';
      modal.setAttribute('aria-hidden', 'true');
      releaseFocusTrap(modal);
      try { if (modal._prevFocus) modal._prevFocus.focus(); } catch (e) {}
    }

    let _focusTrapHandler = null;
    function trapFocus(modal) {
      const focusable = 'a[href], area[href], input:not([disabled]), select:not([disabled]), textarea:not([disabled]), button:not([disabled]), [tabindex]:not([tabindex="-1"])';
      const nodes = Array.from(modal.querySelectorAll(focusable));
      if (!nodes.length) return;
      const first = nodes[0];
      const last = nodes[nodes.length - 1];
      _focusTrapHandler = function(e) {
        if (e.key !== 'Tab') return;
        if (e.shiftKey) { if (document.activeElement === first) { e.preventDefault(); last.focus(); } }
        else { if (document.activeElement === last) { e.preventDefault(); first.focus(); } }
      };
      document.addEventListener('keydown', _focusTrapHandler);
    }

    function releaseFocusTrap(modal) {
      if (_focusTrapHandler) { document.removeEventListener('keydown', _focusTrapHandler); _focusTrapHandler = null; }
    }

    function showMessage(msg, ok = true) {
      const el = document.getElementById('message');
      el.textContent = msg || '';
      el.style.color = ok ? 'green' : 'red';
      setTimeout(() => { el.textContent = ''; }, 5000);
    }

    function escapeHtml(s) {
      if (s === null || s === undefined) return '';
      s = String(s);
      return s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }
  </script>
</body>
</html>
