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
    if (window.scrollY > 350) document.querySelector('main').scrollIntoView({behavior:'instant'});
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
const search = document.querySelector('#search');
if (search) guides(search);

const calendar = document.querySelector('.calendar');
if (calendar) {
  calendar.addEventListener('click', event => {
    const option = event.target.closest('[data-week]');
    if (!option) return;
    const weekly = option.dataset.week === 'weekly';
    calendar.classList.toggle('weekly',weekly);
    for (const button of calendar.querySelectorAll('button')) {
      button.setAttribute('aria-pressed', String(button === option));
    }
    calendar.querySelector('.cal-total').textContent = weekly
      ? text('16 scheduled runs','١٦ عملية مجدولة') : text('112 scheduled runs','١١٢ عملية مجدولة');
  });
}
