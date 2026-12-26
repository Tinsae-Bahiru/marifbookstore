// Apply the saved preference before the first paint.
try {
  document.documentElement.dataset.theme = localStorage.getItem('maruf-theme') || 'light';
} catch { /* Use light mode when storage is disabled. */ }
