document.querySelectorAll('[data-slides]').forEach(card => {
  let photos = [];
  try { photos = JSON.parse(card.dataset.slides || '[]'); } catch (e) {}
  photos = photos.filter(p => typeof p === 'string' && p.trim() !== '');
  const fallback = 'assets/images/stay-1.jpg';
  const img = document.createElement('img');
  img.className = 'category-image';
  img.alt = '';
  img.onerror = () => { if (!img.src.endsWith('/' + fallback)) img.src = fallback; };
  img.src = photos[0] || fallback;
  card.prepend(img);
  let index = 0;
  if (photos.length > 1) setInterval(() => {
    if (document.hidden) return;
    index = (index + 1) % photos.length;
    const preload = new Image();
    preload.onload = () => { img.src = preload.src; };
    preload.src = photos[index];
  }, 60000);
});
