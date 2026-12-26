// Store and book pages
const booksScript = document.currentScript.src;

// Sorting applies straight away. The other filters wait for their button.
document.querySelector('.sort select')?.addEventListener('change', event => event.target.form.requestSubmit());

// Look inside: show the sample pages larger.
const pageView = document.querySelector('.pageView');
if (pageView) {
  const pages = [...document.querySelectorAll('.spread a')];
  const scroll = pageView.querySelector('.pageScroll');
  const picture = scroll.querySelector('img');
  let current = 0;

  function showPage(number) {
    current = Math.max(0, Math.min(pages.length - 1, number));
    picture.src = pages[current].href;
    picture.alt = pages[current].querySelector('img').alt;
    pageView.querySelector('span').textContent = `Page ${current + 1} of ${pages.length}`;
    pageView.querySelectorAll('[data-turn]').forEach(button => {
      // aria-disabled keeps the keyboard focus on the button.
      button.setAttribute('aria-disabled', String(!pages[current + Number(button.dataset.turn)]));
    });
    scroll.scrollTo((scroll.scrollWidth - scroll.clientWidth) / 2, 0);
  }

  document.querySelectorAll('[data-page]').forEach(link => link.addEventListener('click', event => {
    if (event.ctrlKey || event.metaKey || event.shiftKey) return;
    event.preventDefault();
    pageView.showModal();
    showPage(Number(link.dataset.page));
  }));
  pageView.addEventListener('click', event => {
    const turn = event.target.closest('[data-turn]');
    if (turn) showPage(current + Number(turn.dataset.turn));
    if (event.target === pageView || event.target.closest('[data-shut]')) pageView.close();
  });
  pageView.addEventListener('keydown', event => {
    if (event.key === 'ArrowLeft') showPage(current - 1);
    if (event.key === 'ArrowRight') showPage(current + 1);
  });
}

// Publishing a PDF: draw two sample pages here, because the server cannot read PDFs.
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
  if (pdf.numPages > 1) images.push(await drawPage(await pdf.getPage(second)));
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
  const viewport = page.getViewport({scale: 900 / page.getViewport({scale: 1}).width});
  const canvas = document.createElement('canvas');
  canvas.width = 900;
  canvas.height = Math.round(viewport.height);
  await page.render({canvasContext: canvas.getContext('2d'), viewport}).promise;
  return new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', 0.82));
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
