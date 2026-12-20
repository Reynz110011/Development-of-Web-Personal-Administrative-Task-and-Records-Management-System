/**
 * api.js - the ONLY place that talks to the PHP backend.
 * Works from any page: it finds the project root from its own location (assets/js/api.js),
 * so the folder can be named anything and sit in any XAMPP sub-folder.
 *
 *   const data = await Api.get('auth/session.php');
 *   const data = await Api.post('auth/login.php', { username, password });
 */
(function () {
  const ROOT = new URL('../../', document.currentScript.src).href;   // e.g. http://localhost/malasakit-patrms/
  let csrf = null;

  class ApiError extends Error {
    constructor(message, status) {
      super(message);
      this.status = status;
    }
  }

  async function request(path, options = {}, canRetry = true) {
    const method = options.method || 'GET';
    const headers = { Accept: 'application/json' };

    const requiresCsrf = method !== 'GET';
    if (requiresCsrf) {
      headers['Content-Type'] = 'application/json';
      if (!csrf) await session();
      headers['X-CSRF-Token'] = csrf;
    }

    let res;
    try {
      res = await fetch(ROOT + 'api/' + path, {
        method,
        headers,
        credentials: 'same-origin',
        body: options.body !== undefined ? JSON.stringify(options.body) : undefined,
      });
    } catch (err) {
      throw new ApiError('Cannot reach the server. Check that Apache and MySQL are running.', 0);
    }

    let data = null;
    try {
      data = await res.json();
    } catch (err) {
      data = null;
    }

    // Token expired or session was reset: fetch a new token and try once more.
    if (res.status === 419 && canRetry) {
      csrf = null;
      return request(path, options, false);
    }
    // Signed out (e.g. idle timeout) while using a protected page.
    if (res.status === 401 && !path.startsWith('auth/')) {
      location.replace(ROOT + 'index.html?expired=1');
      return new Promise(() => {});
    }
    if (!res.ok || !data) {
      const err = new ApiError((data && data.message) || 'Something went wrong. Please try again.', res.status);
      err.data = data;   // e.g. data.errors = { username: 'That username is already taken.' }
      throw err;
    }
    return data;
  }

  /** Who is signed in? Also refreshes the CSRF token. */
  async function session() {
    const data = await request('auth/session.php');
    csrf = data.csrf;
    return data;
  }

  window.Api = {
    root: ROOT,
    ApiError,
    session,
    get:  (path) => request(path),
    post: (path, body = {}) => request(path, { method: 'POST', body }),
  };
})();