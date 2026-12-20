/**
 * Shared workspace shell for authenticated PATRMS pages.
 * Needs api.js and auth.js loaded first.
 */
(function () {
  const icons = {
    dashboard: '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>',
    assistance: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16v12H8l-4 3V5Z"/><path d="M8 9h8M8 13h5"/></svg>',
    findings: '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6"/><path d="m16 16 5 5M8 11h6M11 8v6"/></svg>',
    records: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3h9l4 4v14H6V3Z"/><path d="M15 3v5h5M9 12h7M9 16h7"/></svg>',
    reminders: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9ZM10 21h4"/></svg>',
    reports: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20V10h4v10M10 20V4h4v16M16 20v-7h4v7M2 20h20"/></svg>',
    tasks: '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="m7 12 3 3 7-7"/></svg>',
    submissions: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12M7 10l5 5 5-5M5 21h14"/></svg>',
    users: '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="8" r="4"/><path d="M2 21c0-4 3-7 7-7s7 3 7 7M16 7h6M19 4v6"/></svg>',
    logout: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 4H4v16h6M14 8l4 4-4 4M18 12H8"/></svg>',
  };

  function navItem(key, label, href) {
    return `<a class="nav-item" href="${href}" data-page="${key}">
      <span class="nav-icon">${icons[key] || icons.records}</span><span>${label}</span>
    </a>`;
  }

  function initials(name) {
    return String(name || 'User').split(/\s+/).slice(0, 2).map(part => part[0]).join('').toUpperCase();
  }

  function escapeHtml(value) {
    const span = document.createElement('span');
    span.textContent = value;
    return span.innerHTML;
  }

  function workspaceLabel(role) {
    if (role === 'System Administrator') return 'Administration';
    if (role === 'Administrative Staff') return 'Administrative Staff';
    if (role === 'Cluster/Unit Head') return 'Cluster / Unit Head';
    if (role === 'Approving Authority') return 'Approving Authority';
    if (role === 'Records Personnel') return 'Records Personnel';
    return 'Workspace';
  }

  window.Layout = {
    render(user, activePage, mainContent) {
      const allowedRoles = [
        'Administrative Staff', 'System Administrator', 'Cluster/Unit Head',
        'Approving Authority', 'Records Personnel'
      ];
      if (!allowedRoles.includes(user.role)) return false;
      if (document.querySelector('.workspace-shell')) return;

      const root = Api.root;
      const isAdmin = user.role === 'System Administrator';
      const oldHeader = document.querySelector('.topbar');
      const oldMain = mainContent || document.querySelector('main');

      const shell = document.createElement('div');
      shell.className = 'workspace-shell';

      const sidebar = document.createElement('aside');
      sidebar.className = 'sidebar';
      sidebar.innerHTML = `
        <div class="brand">
          <div class="brand-mark">M</div>
          <div><strong>Malasakit</strong><small>PATRMS</small></div>
          <button class="sidebar-close" type="button" aria-label="Close navigation">×</button>
        </div>
        <nav class="sidebar-nav" aria-label="Main navigation">
          <span class="nav-label">${escapeHtml(workspaceLabel(user.role))}</span>
          ${navItem('dashboard', 'Dashboard', root + 'pages/dashboard.html')}
          ${isAdmin
            ? `${navItem('users', 'User Accounts', root + 'pages/masterfiles/users.html')}
               <span class="nav-label nav-label-admin">Masterfiles</span>
               ${navItem('records', 'Roles', root + 'pages/masterfiles/roles.html?v=20261220-active')}
               ${navItem('offices', 'Offices', root + 'pages/masterfiles/offices.html?v=20261220-active')}
               ${navItem('facilities', 'Facilities', root + 'pages/masterfiles/facilities.html?v=20261220-active')}
               ${navItem('document-types', 'Document Types', root + 'pages/masterfiles/document-types.html?v=20261220-active')}
               ${navItem('statuses', 'Statuses', root + 'pages/masterfiles/statuses.html?v=20261220-active')}
               ${navItem('priorities', 'Priorities', root + 'pages/masterfiles/priorities.html?v=20261220-active')}
               ${navItem('report-types', 'Report Types', root + 'pages/masterfiles/report-types.html?v=20261220-active')}
               ${navItem('archive-locations', 'Archive Locations', root + 'pages/masterfiles/archive-locations.html?v=20261220-active')}`
            : user.role === 'Administrative Staff'
              ? `${navItem('assistance', 'Assistance Requests', root + 'pages/modules/assistance-requests/')}
               ${navItem('findings', 'ME Findings', root + 'pages/modules/me-findings/')}
               ${navItem('records', 'Records', root + 'pages/modules/records/')}
               ${navItem('reminders', 'Reminders', root + 'pages/modules/reminders/index.html')}
               ${navItem('reports', 'Reports', root + 'pages/modules/reports/')}
               ${navItem('tasks', 'Tasks', root + 'pages/modules/tasks/')}
               ${navItem('submissions', 'Submissions', root + 'pages/modules/submissions/index.html?v=20261220')}`
              : user.role === 'Cluster/Unit Head'
                ? `${navItem('records', 'Document Review', root + 'pages/modules/document-review/')}
                   ${navItem('findings', 'M&E Findings', root + 'pages/modules/me-findings/')}
                   ${navItem('reports', 'Reports', root + 'pages/modules/reports/')}`
                : user.role === 'Approving Authority'
                  ? `${navItem('records', 'Pending Approvals', root + 'pages/modules/approvals/')}
                     ${navItem('reports', 'Reports', root + 'pages/modules/reports/')}`
                  : user.role === 'Records Personnel'
                    ? `${navItem('records', 'Records for Release', root + 'pages/modules/records-release/')}
                       ${navItem('reports', 'Reports', root + 'pages/modules/reports/')}`
                    : navItem('reports', 'Reports', root + 'pages/modules/reports/')}
        </nav>
        <div class="sidebar-account">
          <div class="account-avatar">${initials(user.name)}</div>
          <div class="account-text"><strong>${escapeHtml(user.name)}</strong><small>${escapeHtml(user.role)}</small></div>
        </div>`;

      const overlay = document.createElement('button');
      overlay.type = 'button';
      overlay.className = 'sidebar-overlay';
      overlay.setAttribute('aria-label', 'Close navigation');

      const app = document.createElement('div');
      app.className = 'app-main';

      const topbar = document.createElement('header');
      topbar.className = 'topbar app-topbar';
      topbar.innerHTML = `
        <div class="topbar-left">
          <button class="menu-toggle" type="button" aria-label="Open navigation" aria-expanded="false">
            <span></span><span></span><span></span>
          </button>
          <div><strong id="workspaceTitle">${escapeHtml(workspaceLabel(user.role))}</strong><small>Malasakit PATRMS</small></div>
        </div>
        <div class="topbar-actions">
          <button class="icon-button notification-button" id="notificationBtn" type="button" aria-label="Notifications" title="Notifications" aria-expanded="false">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9ZM10 21h4"/></svg>
            <span class="notification-dot"></span>
          </button>
          <div class="topbar-user">
            <div class="account-avatar">${initials(user.name)}</div>
            <div><strong>${escapeHtml(user.name)}</strong><small>${escapeHtml(user.role)}</small></div>
          </div>
          <button class="icon-button signout-button" id="layoutLogoutBtn" type="button" aria-label="Sign out" title="Sign out">${icons.logout}</button>
        </div>`;

      app.appendChild(topbar);
      if (oldMain) app.appendChild(oldMain);

      const notificationPanel = document.createElement('section');
      notificationPanel.className = 'notification-panel';
      notificationPanel.id = 'notificationPanel';
      notificationPanel.hidden = true;
      notificationPanel.innerHTML = `
        <div class="notification-head">
          <strong>Notifications</strong>
          <button type="button" id="notificationClose" aria-label="Close notifications">×</button>
        </div>
        <div class="notification-body" id="notificationBody">
          <p>Loading notifications…</p>
        </div>`;
      app.appendChild(notificationPanel);

      shell.appendChild(sidebar);
      shell.appendChild(overlay);
      shell.appendChild(app);
      if (oldHeader) oldHeader.replaceWith(shell);
      else document.body.prepend(shell);

      const pagePath = location.pathname.toLowerCase();
      let resolvedActivePage = activePage;
      if (pagePath.includes('/masterfiles/roles')) resolvedActivePage = 'records';
      if (pagePath.includes('/masterfiles/offices')) resolvedActivePage = 'offices';
      if (pagePath.includes('/masterfiles/facilities')) resolvedActivePage = 'facilities';
      if (pagePath.includes('/masterfiles/document-types')) resolvedActivePage = 'document-types';
      if (pagePath.includes('/masterfiles/statuses')) resolvedActivePage = 'statuses';
      if (pagePath.includes('/masterfiles/priorities')) resolvedActivePage = 'priorities';
      if (pagePath.includes('/masterfiles/report-types')) resolvedActivePage = 'report-types';
      if (pagePath.includes('/masterfiles/archive-locations')) resolvedActivePage = 'archive-locations';
      if (pagePath.includes('/masterfiles/users')) resolvedActivePage = 'users';

      const activeItems = shell.querySelectorAll('.nav-item');
      activeItems.forEach((item) => item.classList.remove('active'));
      shell.querySelector(`[data-page="${resolvedActivePage}"]`)?.classList.add('active');

      const menuToggle = topbar.querySelector('.menu-toggle');
      const closeMenu = () => {
        shell.classList.remove('nav-open');
        menuToggle.setAttribute('aria-expanded', 'false');
      };
      menuToggle.addEventListener('click', () => {
        shell.classList.toggle('nav-open');
        menuToggle.setAttribute('aria-expanded', shell.classList.contains('nav-open') ? 'true' : 'false');
      });
      overlay.addEventListener('click', closeMenu);
      sidebar.querySelector('.sidebar-close').addEventListener('click', closeMenu);

      const notificationButton = topbar.querySelector('#notificationBtn');
      const notificationClose = notificationPanel.querySelector('#notificationClose');
      const notificationBody = notificationPanel.querySelector('#notificationBody');
      notificationButton.addEventListener('click', async () => {
        const willOpen = notificationPanel.hidden;
        notificationPanel.hidden = !willOpen;
        notificationButton.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
        if (!willOpen) return;

        if (user.role !== 'Administrative Staff') {
          notificationBody.innerHTML = '<p class="notification-empty">No notifications requiring action.</p>';
          return;
        }

        try {
          const data = await Api.get('modules/submissions.php?status=all&page=1');
          const due = data.submissions.filter((item) =>
            item.submission_status === 'Due' ||
            item.submission_status === 'Late' ||
            item.submission_status === 'Upcoming'
          ).slice(0, 5);

          notificationBody.innerHTML = due.length
            ? due.map((item) => `
                <button type="button" class="notification-item" data-reminder-url="${Api.root}pages/modules/reminders/index.html">
                  <span class="notification-status ${item.submission_status === 'Late' ? 'late' : ''}"></span>
                  <span><strong>${escapeHtml(item.report_name)}</strong><small>${escapeHtml(item.submission_status)} · Due ${escapeHtml(item.due_date)}</small></span>
                </button>`).join('')
            : '<p class="notification-empty">No pending submission notifications.</p>';
          notificationBody.querySelectorAll('[data-reminder-url]').forEach((item) => {
            item.addEventListener('click', () => { location.href = item.dataset.reminderUrl; });
          });
        } catch (err) {
          notificationBody.innerHTML = '<p class="notification-empty">Unable to load notifications.</p>';
        }
      });
      notificationClose.addEventListener('click', () => {
        notificationPanel.hidden = true;
        notificationButton.setAttribute('aria-expanded', 'false');
        notificationButton.focus();
      });
      document.addEventListener('click', (event) => {
        if (!notificationPanel.hidden &&
            !notificationPanel.contains(event.target) &&
            !notificationButton.contains(event.target)) {
          notificationPanel.hidden = true;
          notificationButton.setAttribute('aria-expanded', 'false');
        }
      });
    },
  };
})();