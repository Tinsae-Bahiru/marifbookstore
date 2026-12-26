const menu = document.querySelector('#menu');
const navigation = document.querySelector('#navigation');
const account = document.querySelector('.account');

function showNavigation(open) {
  navigation.classList.toggle('open', open);
  menu.setAttribute('aria-expanded', String(open));
}

menu.addEventListener('click', () => showNavigation(!navigation.classList.contains('open')));
document.addEventListener('click', event => {
  if (!navigation.contains(event.target) && !menu.contains(event.target)) showNavigation(false);
  if (account && !account.contains(event.target)) account.open = false;
});
document.addEventListener('keydown', event => {
  if (event.key !== 'Escape') return;
  if (account?.open) {
    account.open = false;
    account.querySelector('summary').focus();
  }
  if (navigation.classList.contains('open')) {
    showNavigation(false);
    menu.focus();
  }
});

// On phones the header slides away while reading down and returns when scrolling up.
const topBar = document.querySelector('.shop .top');
let lastScroll = scrollY;
if (topBar) addEventListener('scroll', () => {
  topBar.classList.toggle('tucked', scrollY > lastScroll && scrollY > 160 && !navigation.classList.contains('open'));
  lastScroll = scrollY;
}, {passive: true});

// The empty place on the shelf shows the title being requested.
const wanted = document.querySelector('#wantedTitle');
document.querySelector('[name=requested_title]')?.addEventListener('input', event => {
  wanted.textContent = event.target.value.trim() || 'Your book';
});
document.querySelector('[name=requested_author]')?.addEventListener('input', event => {
  document.querySelector('#wantedAuthor').textContent = event.target.value.trim();
});

document.querySelector('#showPasswords')?.addEventListener('change', event => {
  const form = event.target.form;
  form.elements.current_password.type = form.elements.password.type = event.target.checked ? 'text' : 'password';
});

document.querySelectorAll('.confirm').forEach(form => {
  form.addEventListener('submit', e => {
    if (!confirm('Delete this record? Related reviews, recommendations or requests may also be deleted.')) e.preventDefault();
  });
});
const bag = document.querySelector('.bagform');
bag?.addEventListener('input', () => {
  const submit = document.querySelector('input[value="checkout"]')?.form.querySelector('button');
  if (submit) {
    submit.disabled = true;
    submit.textContent = 'Update bag before submitting';
  }
});
function fallback(img) {
  if (img instanceof HTMLImageElement && img.closest('.avatar')) {
    img.remove();
    return;
  }
  if (img instanceof HTMLImageElement && !img.src.endsWith('/blank.svg')) img.src = 'assets/blank.svg';
}
document.addEventListener('error', event => fallback(event.target), true);
document.querySelectorAll('img').forEach(img => { if (img.complete && !img.naturalWidth) fallback(img); });

// Show or hide the password while typing it.
const peek = document.querySelector('#peek');
if (peek) {
  peek.hidden = false;
  peek.addEventListener('click', () => {
    const input = peek.parentElement.querySelector('input');
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    peek.setAttribute('aria-pressed', String(show));
    peek.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    input.focus();
  });
}

// Change the book shelf on the home page without reloading or jumping.
const shelves = document.querySelector('.shelves');
let shelfRequest = 0;
shelves?.addEventListener('click', async event => {
  const link = event.target.closest('a');
  if (!link || event.ctrlKey || event.metaKey || event.shiftKey) return;
  event.preventDefault();
  const request = ++shelfRequest;
  try {
    const response = await fetch(link.href);
    if (!response.ok) throw new Error();
    const next = new DOMParser().parseFromString(await response.text(), 'text/html');
    const books = next.querySelector('#collection'), title = next.querySelector('#explore h2');
    if (!books || !title) throw new Error();
    if (request !== shelfRequest) return;
    document.querySelector('#collection').replaceWith(document.adoptNode(books));
    document.querySelector('#explore h2').textContent = title.textContent;
    shelves.querySelectorAll('a').forEach(a => a.classList.toggle('active', a === link));
    history.replaceState(null, '', link.href.split('#')[0]);
  } catch {
    location.href = link.href;
  }
});

// The new theme spreads out in a circle from the sun or moon button.
const theme = document.querySelector('#theme');
theme.addEventListener('click', async () => {
  const root = document.documentElement;
  const change = () => {
    root.dataset.theme = root.dataset.theme === 'dark' ? 'light' : 'dark';
    try { localStorage.setItem('maruf-theme', root.dataset.theme); } catch {}
  };
  if (!document.startViewTransition || matchMedia('(prefers-reduced-motion: reduce)').matches) return change();
  const box = theme.getBoundingClientRect();
  const x = box.left + box.width / 2, y = box.top + box.height / 2;
  const radius = Math.hypot(Math.max(x, innerWidth - x), Math.max(y, innerHeight - y));
  try {
    await document.startViewTransition(change).ready;
    root.animate({clipPath: [`circle(0 at ${x}px ${y}px)`, `circle(${radius}px at ${x}px ${y}px)`]},
      {duration: 600, easing: 'cubic-bezier(.4,0,.15,1)', pseudoElement: '::view-transition-new(root)'});
  } catch {}
});

const filterToggle = document.querySelector('.filterToggle');
filterToggle?.addEventListener('click', () => {
  const open = document.querySelector('.filters').classList.toggle('open');
  filterToggle.setAttribute('aria-expanded', String(open));
});

document.addEventListener('submit', async event => {
  const form = event.target;
  if (!form.matches('.wish')) return;
  event.preventDefault();
  const button = form.querySelector('button');
  button.disabled = true;
  try {
    const response = await fetch(location.href, {
      method:'POST', body:new FormData(form), headers:{'X-Requested-With':'fetch'}
    });
    if (!response.ok) throw Error('Unable to update wishlist.');
    const saved = await response.json();
    const active = saved.includes(Number(form.elements.id.value));
    button.setAttribute('aria-pressed', String(active));
    button.setAttribute('aria-label', active ? 'Remove from wishlist' : 'Save to wishlist');
    if (location.search.includes('p=wishlist') || location.search.includes('tab=wishlist')) location.reload();
  } catch {
    alert('Could not update your wishlist. Refresh and try again.');
  } finally { button.disabled = false; }
});

document.addEventListener('DOMContentLoaded', () => {
  const target = document.querySelector('#googleButton');
  if (!target) return;
  if (!window.google?.accounts?.id) {
    target.textContent = 'Google is unavailable. Use email or try again later.';
    return;
  }
  const form = target.closest('form');
  google.accounts.id.initialize({
    client_id:target.dataset.client,
    nonce:target.dataset.nonce,
    callback:response => {
      form.elements.credential.value = response.credential;
      form.submit();
    }
  });
  const width = Math.min(400, target.clientWidth);
  target.replaceChildren();
  google.accounts.id.renderButton(target, {locale:'en',theme:'outline',size:'large',text:'continue_with',width});
});


// Show the selected picture before saving it.
const photo = document.querySelector('.photoForm');
const savedAvatar = photo?.querySelector('.avatar').cloneNode(true);
photo?.addEventListener('change', () => {
  const file = photo.elements.photo.files[0];
  photo.querySelector('button').hidden = true;
  photo.querySelector('.avatar').replaceWith(savedAvatar.cloneNode(true));
  if (!file) return;
  if (file.size > 2 * 1024 * 1024) {
    photo.reset();
    alert('Choose a profile photo up to 2 MB.');
    return;
  }
  const picture = new Image();
  picture.alt = 'Selected photo';
  picture.src = URL.createObjectURL(file);
  picture.onload = () => {
    photo.querySelector('.avatar').replaceChildren(picture);
    photo.querySelector('button').hidden = false;
    URL.revokeObjectURL(picture.src);
  };
  picture.onerror = () => {
    URL.revokeObjectURL(picture.src);
    photo.reset();
    alert('Please select a valid image.');
  };
});

document.querySelector('[data-open]')?.addEventListener('click', event => {
  document.getElementById(event.currentTarget.dataset.open).showModal();
});
document.querySelector('[data-close]')?.addEventListener('click', event => {
  event.currentTarget.closest('dialog').close();
});
document.querySelectorAll('.removePersonal').forEach(form => {
  form.addEventListener('submit', event => {
    if (!confirm('Remove this PDF from your private library?')) event.preventDefault();
  });
});

const bookSearch = document.querySelector('#bookSearch');
bookSearch?.addEventListener('input', () => {
  const query = bookSearch.value.toLowerCase().trim();
  const rows = document.querySelectorAll('tbody tr');
  let found = 0;
  rows.forEach(row => {
    const book = row.cells[1].textContent + ' ' + row.cells[2].textContent;
    row.hidden = !book.toLowerCase().includes(query);
    if (!row.hidden) found++;
  });
  let hint = document.querySelector('.noMatches');
  if (!hint) {
    hint = document.createElement('p');
    hint.className = 'noMatches';
    hint.textContent = 'No matching books.';
    document.querySelector('.scroll').after(hint);
  }
  hint.hidden = found > 0;
});
