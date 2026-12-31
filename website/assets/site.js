'use strict';

const ar = document.documentElement.lang === 'ar';
const language = ar ? 'ar-EG' : 'en';
const text = (en, arabic) => ar ? arabic : en;

function navigation() {
  const button = document.querySelector('.toggle');
  const nav = document.querySelector('#nav');
  const open = state => {
    button.setAttribute('aria-expanded', String(state));
    nav.classList.toggle('visible', state);
  };
  button.hidden = false;
  button.addEventListener('click', () => {
    const opening = !nav.classList.contains('visible');
    open(opening);
    if (opening) nav.querySelector('a').focus();
  });
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && nav.classList.contains('visible')) {
      open(false);
      button.focus();
    }
  });
  document.addEventListener('click', event => {
    if (!button.contains(event.target)) open(false);
  });
  document.addEventListener('focusin', event => {
    if (!event.target.closest('.top')) open(false);
  });
  const locale = document.querySelector('.lang');
  const link = locale.href;
  function sync() { locale.href = link + location.hash; }
  window.addEventListener('hashchange', sync);
  sync();
}

function recipe(panel) {
  const save = panel.querySelector('.save');
  const notice = panel.querySelector('.notice');
  const checked = () => [...panel.querySelectorAll('input:checked')];
  const groups = () => checked().filter(el => !el.disabled).map(el => el.value);
  const format = new Intl.NumberFormat(language, {maximumFractionDigits: 2});
  save.hidden = false;

  function recalculate() {
    const selected = checked();
    const mb = selected.reduce((acc, box) => acc + Number(box.dataset.size), 0);
    const counts = ['','مكوّن واحد','مكوّنان','٣ مكوّنات','٤ مكوّنات'];
    panel.querySelector('.count').textContent = text(
      selected.length + (selected.length === 1 ? ' item' : ' items'), counts[selected.length]);
    panel.querySelector('.size').textContent = mb >= 1000 ? format.format(mb / 1000) + ' GB' : format.format(mb) + ' MB';
    save.disabled = !groups().length;
    notice.textContent = save.disabled
      ? text('Pick a file group or use Database export in WordPress.', 'حدّد مجموعة ملفات أو استخدم تصدير قاعدة البيانات في ووردبريس.')
      : text('JSON settings only', 'ملف JSON للاختيارات فقط');
  }
  panel.addEventListener('change', recalculate);
  window.addEventListener('pageshow', recalculate);
  recalculate();

  save.addEventListener('click', () => {
    const content = {format: 'ssk-recipe/1', groups: groups()};
    if (!content.groups.length) return;
    const anchor = document.createElement('a');
    anchor.href = URL.createObjectURL(new Blob([JSON.stringify(content)], {type: 'application/json'}));
    anchor.download = 'siteskiff-recipe.json';
    panel.append(anchor);
    anchor.click();
    anchor.remove();
    setTimeout(() => URL.revokeObjectURL(anchor.href), 5000);
    notice.textContent = text('Open Portable site → Load recipe in SiteSkiff.', 'افتح حزمة الموقع ← استيراد الاختيارات في SiteSkiff.');
  });
}

function guides(input) {
  const entries = [...document.querySelectorAll('article')];
  const results = document.querySelector('.matches');
  const normalize = value => value.toLowerCase().normalize('NFKD').replace(/\p{M}/gu, '');
  const contents = entries.map(article => normalize(article.textContent));
  const links = [...document.querySelectorAll('aside nav a')];
  const update = () => {
    const query = normalize(input.value.trim());
    let count = 0;
    entries.forEach((article, index) => {
      article.hidden = links[index].hidden = !contents[index].includes(query);
      if (!article.hidden) count++;
    });
    results.textContent = !query ? '' : count
      ? text('Matching guides · ', 'عدد النتائج · ') + count.toLocaleString(language)
      : text('No matches. Try “backup” or clear your search.', 'لا توجد نتائج. جرّب «نسخة» أو امسح البحث.');
  };
  input.addEventListener('input', () => {
    update();
    if (window.scrollY > input.offsetHeight) document.querySelector('main').scrollIntoView({behavior:'instant'});
  });
  input.addEventListener('keydown', e => {
    if (e.key === 'Enter') links.find(link => !link.hidden)?.click();
  });
  function highlight() {
    links.forEach(link => {
      if (link.hash === location.hash) link.setAttribute('aria-current', 'location');
      else link.removeAttribute('aria-current');
    });
  }
  window.addEventListener('hashchange', () => {
    const target = entries.find(item => '#' + item.id === location.hash);
    if (target?.hidden) {
      input.value = '';
      update();
      target.scrollIntoView();
    }
    highlight();
  });
  highlight();
  update();
}

function copyCommands() {
  for (const button of document.querySelectorAll('.copy')) {
    button.hidden = false;
    const status = button.nextElementSibling;
    const code = button.previousElementSibling;
    let timer;
    button.addEventListener('click', async () => {
      clearTimeout(timer);
      try {
        await navigator.clipboard.writeText(code.textContent);
        status.textContent = text('Copied', 'تم النسخ');
      } catch {
        const selection = window.getSelection();
        selection.selectAllChildren(code);
        status.textContent = text('Select Copy on your device', 'استخدم أمر النسخ من جهازك');
      }
      timer = setTimeout(() => { status.textContent = ''; }, 3500);
    });
  }
}

navigation();
copyCommands();
const panel = document.querySelector('.chooser');
if (panel) recipe(panel);
const search = document.querySelector('#search');
if (search) guides(search);
