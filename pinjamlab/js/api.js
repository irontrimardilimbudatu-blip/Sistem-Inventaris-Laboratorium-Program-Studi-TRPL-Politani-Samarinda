(() => {
  async function request(action, payload) {
    const state = window.PinjamlabState || {};
    const options = {
      method: payload === undefined ? 'GET' : 'POST',
      credentials: 'same-origin',
      cache: 'no-store',
      headers: { Accept: 'application/json' }
    };

    if (payload !== undefined) {
      options.headers['Content-Type'] = 'application/json';
      options.headers['X-CSRF-Token'] = state.csrfToken || '';
      options.body = JSON.stringify(payload);
    }

    let response;
    try {
      response = await fetch(`api.php?action=${encodeURIComponent(action)}`, options);
    } catch (error) {
      throw new Error('Tidak dapat terhubung ke server lokal. Pastikan Apache dan MySQL aktif, lalu buka aplikasi melalui localhost.');
    }

    let result;
    try {
      result = await response.json();
    } catch (error) {
      throw new Error('Server tidak mengirim respons JSON. Pastikan aplikasi dibuka melalui Apache dan konfigurasi PHP tersedia.');
    }

    if (!response.ok || !result.ok) {
      throw new Error(result.error || 'Permintaan ke server gagal.');
    }

    return result;
  }

  async function refresh() {
    const state = await request('bootstrap');
    window.PinjamlabState = state;
    return state;
  }

  window.PinjamlabApi = {
    ready: refresh(),
    refresh,
    post: request
  };
})();
