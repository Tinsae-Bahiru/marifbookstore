// Store and book pages
const booksScript = document.currentScript.src;

// Sorting applies straight away. The other filters wait for their button.
document.querySelector('.sort select')?.addEventListener('change', event => event.target.form.requestSubmit());

// Look inside: a full-screen book. Each leaf of paper has a front and a back,
// and is cut into narrow strips so that it bends while it turns.
const reader = document.querySelector('.reader');
if (reader) {
  const STRIPS = 10;
  const book = reader.querySelector('.flipbook');
  const counter = reader.querySelector('.readerCount');
  const samples = JSON.parse(reader.dataset.pages);
  const cover = document.querySelector('.jacket .cover, main .cover').src;
  const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;
  let leaves = [], open = 0, single = false, moving = null;

  function build() {
    single = innerWidth < 760 && innerHeight > innerWidth;
    // Two pages side by side need a back on every leaf. On a phone each leaf has one page.
    const faces = single
      ? [cover, ...samples, 'last'].map(front => [front, 'paper'])
      : [[cover, 'endpaper']];
    if (!single) {
      for (let i = 0; i < samples.length; i += 2) faces.push([samples[i], samples[i + 1] ?? 'paper']);
      faces.push(['last', 'paper']);
    }
    book.replaceChildren();
    book.classList.toggle('single', single);
    leaves = faces.map(([front, back]) => {
      const leaf = document.createElement('div');
      leaf.className = 'leaf';
      const strips = [];
      let parent = leaf;
      for (let i = 0; i < STRIPS; i++) {
        const strip = document.createElement('div');
        strip.className = 'strip';
        strip.append(sheet('front', front, i), sheet('back', back, STRIPS - 1 - i));
        parent.append(strip);
        strips.push(strip);
        parent = strip;
      }
      if (front === 'last') {
        const last = reader.querySelector('.lastPage').cloneNode(true);
        last.classList.add('shown');
        leaf.append(last);
      }
      book.append(leaf);
      return {leaf, strips, turned: 0};
    });
    open = Math.min(open, leaves.length - 1);
    leaves.forEach((_, i) => bend(i, i < open ? 1 : 0));
    update();
  }

  function sheet(name, content, column) {
    const element = document.createElement('div');
    element.className = `sheet ${name}`;
    if (content === 'endpaper') element.classList.add('endpaper');
    else if (content !== 'paper' && content !== 'last') {
      element.style.backgroundImage = `url("${content}")`;
      element.style.backgroundPosition = `${column / (STRIPS - 1) * 100}% 0`;
    }
    return element;
  }

  // turned: 0 = lying on the right, 1 = lying on the left.
  function bend(index, turned) {
    const {leaf, strips} = leaves[index];
    leaves[index].turned = turned;
    const curl = Math.sin(turned * Math.PI) * 58;
    leaf.style.transform = `rotateY(${-180 * turned + curl * .55}deg)`;
    strips.forEach((strip, i) => {
      strip.style.transform = i ? `rotateY(${-curl / (STRIPS - 1)}deg)` : '';
    });
    leaf.style.setProperty('--shade', Math.sin(turned * Math.PI) * .35);
    // The leaf that is higher in the pile is drawn on top.
    leaf.style.zIndex = turned > .5 ? index + 1 : leaves.length - index;
  }

  function update() {
    book.classList.toggle('closed', open === 0 && !single);
    leaves.forEach(({leaf}, i) => {
      leaf.style.visibility = Math.abs(i - open) <= 2 ? '' : 'hidden';
      leaf.inert = i !== open;
    });
    reader.querySelectorAll('[data-turn]').forEach(button => {
      button.setAttribute('aria-disabled', String(!leaves[open + Number(button.dataset.turn)]));
    });
    const last = samples.length;
    const first = single ? open : open * 2 - 1;
    counter.textContent = open === 0 ? 'Cover'
      : open === leaves.length - 1 ? 'End of the sample'
      : single || first === last ? `Page ${first} of ${last}`
      : `Pages ${first}–${first + 1} of ${last}`;
  }

  // Move one leaf from where it is now to the left (1) or to the right (0).
  function settle(index, goal) {
    const from = leaves[index].turned;
    const time = calm ? 0 : 250 + 650 * Math.abs(goal - from);
    const begin = performance.now();
    open = goal ? index + 1 : index;
    update();
    leaves[index].leaf.style.visibility = '';
    const run = moving = {index, goal};
    function frame(now) {
      if (moving !== run) return;
      const part = time ? Math.min(1, Math.max(0, now - begin) / time) : 1;
      const eased = part < .5 ? 2 * part * part : 1 - (2 - 2 * part) ** 2 / 2;
      bend(index, from + (goal - from) * eased);
      if (part < 1) requestAnimationFrame(frame);
      else moving = null;
    }
    requestAnimationFrame(frame);
  }

  function finish() {
    if (!moving) return;
    bend(moving.index, moving.goal);
    moving = null;
  }

  function turn(step) {
    finish();
    if (!leaves[open + step]) return;
    settle(step > 0 ? open : open - 1, step > 0 ? 1 : 0);
  }

  // Hold a page and pull it across, or just tap it.
  let hold = null;
  book.addEventListener('pointerdown', event => {
    if (event.button || event.target.closest('button')) return;
    finish();
    const box = book.getBoundingClientRect();
    const spine = single ? box.left : box.left + box.width / 2;
    const right = single || event.clientX > spine;
    hold = {x: event.clientX, right, width: box.width * (single ? 1 : .5), moved: false};
  });
  addEventListener('pointermove', event => {
    if (!hold) return;
    const distance = event.clientX - hold.x;
    if (!hold.moved) {
      if (Math.abs(distance) < 8) return;
      const index = single ? (distance < 0 ? open : open - 1) : (hold.right ? open : open - 1);
      if (index < 0 || index >= leaves.length - 1) { hold = null; return; }
      Object.assign(hold, {moved: true, index, start: leaves[index].turned});
      leaves[index].leaf.style.visibility = '';
      if (index === 0) book.classList.remove('closed');
    }
    const amount = hold.start - distance / (hold.width * (single ? 1 : 1.7));
    bend(hold.index, Math.max(0, Math.min(1, amount)));
  });
  addEventListener('pointerup', () => {
    if (!hold) return;
    const held = hold;
    hold = null;
    if (!held.moved) return turn(held.right ? 1 : -1);
    const {turned} = leaves[held.index];
    settle(held.index, (held.start ? turned > .75 : turned > .25) ? 1 : 0);
  });
  addEventListener('pointercancel', () => {
    if (hold?.moved) settle(hold.index, hold.start);
    hold = null;
  });

  document.querySelectorAll('[data-open-book]').forEach(link => link.addEventListener('click', event => {
    if (event.ctrlKey || event.metaKey || event.shiftKey) return;
    event.preventDefault();
    open = 0;
    reader.showModal();
    // The pages keep the shape of the real ones.
    const page = document.querySelector('.spread img');
    if (page.naturalWidth) book.style.setProperty('--shape', page.naturalWidth / page.naturalHeight);
    build();
    if (!calm) setTimeout(() => { if (reader.open && open === 0 && !hold) turn(1); }, 700);
  }));
  reader.addEventListener('click', event => {
    const button = event.target.closest('[data-turn]');
    if (button) turn(Number(button.dataset.turn));
    if (event.target.closest('[data-close]')) reader.close();
  });
  reader.addEventListener('keydown', event => {
    if (event.key === 'ArrowLeft') turn(-1);
    if (event.key === 'ArrowRight') turn(1);
  });
  addEventListener('resize', () => {
    const narrow = innerWidth < 760 && innerHeight > innerWidth;
    if (reader.open && narrow !== single) { open = 0; moving = null; build(); }
  });
}

// Publishing a PDF: draw the first page and seven story pages here, because the server cannot read PDFs.
async function samplePages(file) {
  const pdfjs = await import('./pdfjs/pdf.min.js');
  pdfjs.GlobalWorkerOptions.workerSrc = new URL('pdfjs/pdf.worker.min.js', booksScript).href;
  const pdf = await pdfjs.getDocument({data: await file.arrayBuffer(), isEvalSupported: false}).promise;
  let second = 2;
  for (let number = 2; number <= Math.min(40, pdf.numPages); number++) {
    const content = await (await pdf.getPage(number)).getTextContent();
    if (isStory(content.items.map(item => item.str + (item.hasEOL ? ' ' : '')).join(''))) {
      second = number;
      break;
    }
  }
  const images = [await drawPage(await pdf.getPage(1))];
  for (let number = second; number < second + 7 && number <= pdf.numPages; number++) {
    images.push(await drawPage(await pdf.getPage(number)));
  }
  return images;
}

// A story page has plenty of words and is not a contents or copyright page.
function isStory(text) {
  const words = text.split(/[\s፡]+/);
  return words.length > 170
    && !/contents|copyright|isbn|all rights|\.{4}/i.test(text)
    && words.filter(word => /^\d+\.?$/.test(word)).length < 6;
}

async function drawPage(page) {
  const viewport = page.getViewport({scale: 800 / page.getViewport({scale: 1}).width});
  const canvas = document.createElement('canvas');
  canvas.width = 800;
  canvas.height = Math.round(viewport.height);
  await page.render({canvasContext: canvas.getContext('2d'), viewport}).promise;
  return new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', 0.75));
}

document.querySelectorAll('input[name=pdf]').forEach(input => {
  const form = input.form;
  if (!['book_pdf', 'save'].includes(form.elements.action.value)) return;
  form.addEventListener('submit', async event => {
    if (!input.files[0]) return;
    event.preventDefault();
    const button = form.querySelector('button');
    button.disabled = true;
    button.textContent = 'Making sample pages…';
    try {
      const tooSlow = new Promise((_, reject) => setTimeout(() => reject(new Error('Too slow')), 30000));
      const images = await Promise.race([samplePages(input.files[0]), tooSlow]);
      images.forEach((image, i) => {
        const files = new DataTransfer();
        files.items.add(new File([image], `preview${i + 1}.jpg`, {type: 'image/jpeg'}));
        const hidden = document.createElement('input');
        Object.assign(hidden, {type: 'file', name: `preview${i + 1}`, hidden: true, files: files.files});
        form.append(hidden);
      });
    } catch (error) {
      console.warn('No sample pages were made.', error);
    }
    button.textContent = 'Publishing…';
    form.submit();
  });
});
