window.dataBarangInventaris = [];

(() => {
  const photoMap = {
    1: 'image1.jpg', 2: 'image2.jpg', 3: 'image3.jpg', 4: 'image4.jpg',
    5: 'image5.jpg', 6: 'image6.jpg', 7: 'image7.jpg', 8: 'image8.jpg',
    9: 'image9.jpg', 10: 'image10.jpg', 11: 'image11.jpg', 12: 'image12.jpg',
    13: 'image13.jpg', 14: 'image14.jpg', 15: 'image15.jpg', 16: 'image16.jpg',
    17: 'image17.jpg', 18: 'image18.jpg', 19: 'image19.jpg', 20: 'image20.jpg',
    21: 'image21.jpg', 22: 'image22.jpg', 23: 'image23.jpg', 24: 'image24.jpg',
    25: 'image25.jpg', 26: 'image26.jpg', 27: 'image27.jpg', 28: 'image27.jpg',
    29: 'image28.jpg', 30: 'image29.jpg', 31: 'image30.jpg',
    33: 'image31.jpg', 34: 'image32.jpg', 35: 'image32.jpg', 36: 'image32.jpg',
    39: 'image33.jpg', 40: 'image34.jpg', 41: 'image35.jpg', 42: 'image36.jpg',
    43: 'image37.jpg', 44: 'image38.jpg', 45: 'image39.jpg', 46: 'image11.jpg',
    47: 'image40.jpg', 48: 'image41.jpg', 49: 'image42.jpg', 50: 'image43.jpg',
    51: 'image44.jpg'
  };

  function renderCatalog() {
    const list = document.getElementById('katalog-items-list');
    if (!list) return;

    list.replaceChildren();
    window.dataBarangInventaris.forEach((barang) => {
      const card = document.createElement('div');
      card.className = 'card catalog-card';
      card.dataset.category = barang.kategori;
      card.dataset.itemNo = String(barang.nomor);

      const thumbnail = document.createElement('div');
      thumbnail.className = 'item-thumb inventory-thumb';
      thumbnail.setAttribute('aria-hidden', 'true');
      const photoFile = photoMap[barang.nomor];
      if (photoFile) {
        const image = document.createElement('img');
        image.src = `assets/inventory/${photoFile}`;
        image.alt = barang.nama;
        image.loading = 'lazy';
        thumbnail.appendChild(image);
      } else {
        thumbnail.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m3 7 9-4 9 4-9 4-9-4Z"/><path d="M3 7v10l9 4 9-4V7"/><path d="M12 11v10"/></svg>';
      }

      const info = document.createElement('div');
      info.className = 'item-info';
      const meta = document.createElement('span');
      meta.className = 'meta';
      meta.textContent = `No. ${barang.nomor} · ${barang.kategori === 'alat' ? 'Alat' : 'Bahan'}`;
      const name = document.createElement('span');
      name.className = 'name';
      name.textContent = barang.nama;
      const specification = document.createElement('span');
      specification.className = 'spec';
      specification.textContent = barang.spesifikasi;
      const row = document.createElement('div');
      row.className = 'card-row-between';
      const volume = document.createElement('span');
      volume.className = 'volume';
      volume.textContent = `Volume: ${barang.volume}`;
      const addButton = document.createElement('button');
      addButton.type = 'button';
      addButton.className = 'add-btn';
      addButton.dataset.addItem = '';
      addButton.setAttribute('aria-label', `Tambah ${barang.nama}`);
      addButton.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>';

      row.append(volume, addButton);
      info.append(meta, name, specification, row);
      card.append(thumbnail, info);
      list.appendChild(card);
    });

    const itemCount = document.getElementById('katalog-item-count');
    if (itemCount) itemCount.textContent = `${window.dataBarangInventaris.length} barang`;
  }

  window.PinjamlabData = { renderCatalog };

  window.PinjamlabApi.ready.then((state) => {
    window.dataBarangInventaris = state.inventory;
    renderCatalog();
  }).catch((error) => {
    console.error('Gagal memuat inventaris dari server.', error);
    const list = document.getElementById('katalog-items-list');
    if (list) {
      const message = document.createElement('div');
      message.className = 'card workflow-message';
      message.textContent = `Inventaris tidak dapat dimuat: ${error.message}`;
      list.replaceChildren(message);
    }
  });
})();
