/**
 * auth.js - login / logout / page protection. Needs api.js loaded first.
 *
 *   Login page:      Auth.redirectIfSignedIn()
 *   Protected page:  const user = await Auth.requireLogin()
 */
const Auth = {
  /** Login page: skip the form if the person is already signed in. */
  async redirectIfSignedIn() {
    const s = await Api.session();
    if (s.authenticated) location.replace(Api.root + 'pages/dashboard.html');
  },

  /** Protected pages: send visitors to the login page, otherwise return the user. */
  async requireLogin() {
    const s = await Api.session();
    if (!s.authenticated) {
      location.replace(Api.root + 'index.html');
      return new Promise(() => {});
    }
    return s.user;
  },

  async login(username, password) {
    return Api.post('auth/login.php', { username, password });
  },

  async logout() {
    const dialog = document.getElementById('logoutConfirmDialog');
    const confirmButton = dialog && dialog.querySelector('#confirmLogoutBtn');
    if (confirmButton) {
      confirmButton.disabled = true;
      confirmButton.textContent = 'Signing out…';
    }
    try {
      await Promise.race([
        Api.post('auth/logout.php'),
        new Promise((resolve) => setTimeout(resolve, 3000)),
      ]);
    } catch (err) {
      console.error('Logout request failed:', err);
    } finally {
      if (dialog) dialog.close();
      document.body.classList.remove('is-loading');
      location.replace(Api.root + 'index.html?logged_out=1');
    }
  },

  confirmLogout() {
    const existing = document.getElementById('logoutConfirmDialog');
    if (existing) existing.remove();

    const dialog = document.createElement('dialog');
    dialog.id = 'logoutConfirmDialog';
    dialog.className = 'logout-confirm';
    dialog.setAttribute('aria-labelledby', 'logoutConfirmTitle');
    dialog.innerHTML = `
      <div class="logout-confirm-icon" aria-hidden="true">
        <svg viewBox="0 0 24 24"><path d="M10 4H4v16h6M14 8l4 4-4 4M18 12H8"/></svg>
      </div>
      <h2 id="logoutConfirmTitle">Sign out?</h2>
      <p>Are you sure you want to end your Malasakit PATRMS session?</p>
      <div class="logout-confirm-actions">
        <button type="button" class="btn" id="cancelLogoutBtn">Cancel</button>
        <button type="button" class="btn btn-primary" id="confirmLogoutBtn">Sign out</button>
      </div>`;
    document.documentElement.appendChild(dialog);

    dialog.querySelector('#cancelLogoutBtn').addEventListener('click', () => dialog.close());
    dialog.querySelector('#confirmLogoutBtn').addEventListener('click', () => this.logout());
    dialog.addEventListener('cancel', (event) => {
      event.preventDefault();
      dialog.close();
    });
    if (typeof dialog.showModal === 'function') {
      dialog.showModal();
    } else {
      dialog.remove();
    }
  },

  confirmAction(options = {}) {
    return new Promise((resolve) => {
      const title = options.title || 'Confirm action';
      const message = options.message || 'Are you sure you want to continue?';
      const confirmText = options.confirmText || 'Continue';
      const cancelText = options.cancelText || 'Cancel';
      const tone = options.tone === 'danger' ? ' is-danger' : '';

      const overlay = document.createElement('div');
      overlay.className = 'app-confirm-overlay';
      overlay.setAttribute('role', 'presentation');
      const dialog = document.createElement('div');
      dialog.className = 'app-confirm app-confirm-panel';
      dialog.setAttribute('role', 'dialog');
      dialog.setAttribute('aria-modal', 'true');
      dialog.setAttribute('aria-labelledby', 'appConfirmTitle');
      dialog.innerHTML = `
        <div class="app-confirm-icon${tone}" aria-hidden="true">
          <svg viewBox="0 0 24 24"><path d="M12 9v4M12 17v.01M10.3 4.1 2.8 17a2 2 0 0 0 1.7 3h15a2 2 0 0 0 1.7-3L13.7 4.1a2 2 0 0 0-3.4 0Z"/></svg>
        </div>
        <h2 id="appConfirmTitle">${escapeModalText(title)}</h2>
        <p>${escapeModalText(message)}</p>
        <div class="app-confirm-actions">
          <button type="button" class="btn" id="appConfirmCancel">${escapeModalText(cancelText)}</button>
          <button type="button" class="btn ${tone ? 'btn-danger' : 'btn-primary'}" id="appConfirmAccept">${escapeModalText(confirmText)}</button>
        </div>`;

      overlay.appendChild(dialog);
      document.documentElement.appendChild(overlay);
      let settled = false;
      const finish = (accepted) => {
        if (settled) return;
        settled = true;
        overlay.remove();
        resolve(accepted);
      };
      dialog.querySelector('#appConfirmCancel').addEventListener('click', () => finish(false));
      dialog.querySelector('#appConfirmAccept').addEventListener('click', () => finish(true));
      dialog.addEventListener('cancel', (event) => {
        event.preventDefault();
        finish(false);
      });
      overlay.setAttribute('open', '');
      dialog.querySelector('#appConfirmCancel')?.focus();
    });
  },

  showMessage(title, message) {
    return new Promise((resolve) => {
      const overlay = document.createElement('div');
      overlay.className = 'app-confirm-overlay';
      overlay.setAttribute('role', 'presentation');
      const dialog = document.createElement('div');
      dialog.className = 'app-confirm app-confirm-panel';
      dialog.setAttribute('role', 'dialog');
      dialog.setAttribute('aria-modal', 'true');
      dialog.setAttribute('aria-labelledby', 'appMessageTitle');
      dialog.innerHTML = `
        <div class="app-confirm-icon" aria-hidden="true">
          <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8v.01"/></svg>
        </div>
        <h2 id="appMessageTitle">${escapeModalText(title)}</h2>
        <p>${escapeModalText(message)}</p>
        <div class="app-confirm-actions">
          <button type="button" class="btn btn-primary" id="appMessageOk">OK</button>
        </div>`;
      overlay.appendChild(dialog);
      document.documentElement.appendChild(overlay);
      dialog.querySelector('#appMessageOk').addEventListener('click', () => {
        overlay.remove();
        resolve();
      });
      dialog.addEventListener('cancel', (event) => {
        event.preventDefault();
        overlay.remove();
        resolve();
      });
      overlay.setAttribute('open', '');
    });
  },
};

function escapeModalText(value) {
  const span = document.createElement('span');
  span.textContent = value == null ? '' : String(value);
  return span.innerHTML;
}

// Central sign-out handler: covers shared-layout pages and standalone pages.
document.addEventListener('click', (event) => {
  const button = event.target.closest('#layoutLogoutBtn, #fallbackLogoutBtn, #logoutBtn');
  if (!button) return;
  event.preventDefault();
  event.stopPropagation();
  Auth.confirmLogout();
});

// Pressing the browser's Back button after signing out must not show a cached private page.
window.addEventListener('pageshow', (e) => {
  if (e.persisted && document.body.dataset.protected !== undefined) location.reload();
});