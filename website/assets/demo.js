/* The rehearsal is isolated from WordPress. It never takes an upload or a secret. */
(() => {
  'use strict';
  const root = document.querySelector('#demo');
  if (!root) return;
  const $ = selector => root.querySelector(selector);
  const model = SkiffDemo;
  const t = text;
  const task = $('#task');
  const storage = 'siteskiff.sample.v1';
  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  const number = n => n.toLocaleString(language, {maximumFractionDigits:2});
  const size = n => n >= 1000 ? number(n / 1000) + ' GB' : number(n) + ' MB';
  const icon = key => $('#icon-' + key).innerHTML;
  const action = (key, label, glyph, secondary = false) =>
    `<button type="button" class="${secondary ? 'quiet' : 'btn ts-button'}" data-do="${key}">${glyph ? icon(glyph) : ''}${label}</button>`;
  const back = () => action('back',t('Back','رجوع'), null,true);
  const controls = (...buttons) => `<div class="controls">${buttons.join('')}</div>`;
  const info = (key, value) => `<div><dt>${key}</dt><dd>${value}</dd></div>`;
  const sample = '<bdi>atlas.ssk.zip</bdi>';
  const from = '<bdi>atlas.test</bdi>';
  const to = '<bdi>harbor.test</bdi>';
  const areas = {
    both:t('Content & images','المحتوى والصور'),
    content:t('Content only','المحتوى فقط'),
    images:t('Images only','الصور فقط')
  };
  const jobs = {
    packing:[t('Creating backup','إنشاء النسخة'),t('Scanning files','فحص الملفات'),t('Copying files and tables','نسخ الملفات والجداول'),t('Verifying the package','التحقق من الحزمة')],
    sending:[t('Transferring backup','نقل النسخة'),t('Opening the private inbox','فتح صندوق الاستلام الخاص'),t('Sending package parts','إرسال أجزاء الحزمة'),t('Checking the received copy','فحص النسخة المستلمة')],
    applying:[t('Restoring selection','استرجاع الاختيارات'),t('Saving the previous state','حفظ الحالة السابقة'),t('Switching selected data','تبديل البيانات المحدّدة'),t('Checking the test site','فحص الموقع التجريبي')],
    undoing:[t('Rolling back','التراجع عن الاسترجاع'),t('Opening recovery point','فتح نقطة الرجوع'),t('Restoring previous data','استعادة البيانات السابقة'),t('Checking the original state','فحص الحالة الأصلية')]
  };
  const checks = p => info(t('Content tables','جداول المحتوى'),number(p.tables)) +
    info(t('Local images','صور محلية'),number(p.images)) + info(t('Updated URLs','روابط تتغيّر'),number(p.urls));
  const option = (type, value, label) => `<button data-do="${type}" data-value="${value}" aria-pressed="${state[type]===value}">${label}</button>`;
  let state = model.initial();
  try { state = model.resume(JSON.parse(sessionStorage.getItem(storage))); } catch { /* ephemeral mode */ }
  const save = () => {
    try { sessionStorage.setItem(storage, JSON.stringify(state)); } catch { /* storage is optional */ }
  };
  let timer, previousPhase;
  const step = () => {
    if (['choose','packing'].includes(state.phase)) return 0;
    return ['connect','pair','sending'].includes(state.phase) ? 1 : 2;
  };
  function destination() {
    const {before, after} = model.comparison(state);
    const title = state.phase === 'reverted' ? t('Previous site restored','استُعيد الموقع السابق') :
      state.phase === 'done' ? t('After restore','بعد الاسترجاع') :
      state.phase === 'undoing' ? t('Reversing changes','التراجع عن التغييرات') :
      t('Planned changes','التغييرات المتوقعة');
    const row = (key, name) => {
      const diff = before[key] !== after[key];
      return `<tr><th scope="row">${name}</th><td>${number(before[key])}</td>
        <td class="${diff ? 'different' : ''}">${number(after[key])}</td></tr>`;
    };
    return `<div class="summary-top"><span>${title}</span>${to}</div>
      <table><thead><tr><th scope="col">${t('Sample data','بيانات تجريبية')}</th>
      <th scope="col">${t('Before','قبل')}</th><th scope="col">${t('After','بعد')}</th></tr></thead>
      <tbody>${row('posts',t('Posts','المقالات'))}${row('images',t('Images','الصور'))}${row('users',t('Users','المستخدمون'))}</tbody></table>
      <div class="example">${t('Sample page','مثال لصفحة')}<bdi>harbor.test${after.slug}</bdi></div>`;
  }
  function summary() {
    const compare = step() === 2;
    $('.detail').hidden = compare;
    $('.compare').hidden = !compare;
    if (compare) {
      $('.compare').innerHTML = destination();
      return;
    }
    const total = model.total(state);
    const keys = model.keys(state);
    $('.count').textContent = t(keys.length === 1 ? '1 component' : number(keys.length)+' components',
      ['','مكوّن واحد','مكوّنان','٣ مكوّنات','٤ مكوّنات'][keys.length]);
    $('.size').textContent = size(total.mb);
    $('#files').textContent = number(total.files);
    let offset = 0;
    for (const key of Object.keys(model.parts)) {
      const share = keys.includes(key) ? model.parts[key].mb * 100 / total.mb : 0;
      const arc = $('.gauge .' + key);
      arc.setAttribute('stroke-dasharray', `${Math.max(0,share - (keys.length > 1 ? 0.85 : 0))} 100`);
      arc.setAttribute('stroke-dashoffset', -offset);
      offset += share;
    }
    for (const control of root.querySelectorAll('.row input:enabled')) {
      control.checked = state.groups.includes(control.value);
    }
    for (const btn of root.querySelectorAll('#choose button')) btn.disabled = state.groups.length === 0;
    if (!state.groups.length) $('.notice').textContent = t('Pick at least one file group. For tables alone, use Database export in WordPress.',
      'اختَر مجموعة ملفات واحدة على الأقل. للجداول وحدها استخدم تصدير قاعدة البيانات في ووردبريس.');
  }

  function downloadRecipe() {
    if (!state.groups.length) return;
    const data = {format:'ssk-recipe/1', groups:state.groups};
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([JSON.stringify(data)],{type:'application/json'}));
    a.download = 'siteskiff-recipe.json';
    root.append(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(a.href), 5000);
    $('.notice').textContent = t('Settings only. In SiteSkiff, open Portable site → Load recipe.',
      'الملف يحفظ الاختيارات فقط. افتح حزمة الموقع ← استيراد الاختيارات في الإضافة.');
  }

  function progressView() {
    const s = state;
    const sending = s.phase === 'sending';
    const pause = s.paused ? action('resume',t('Resume','استكمال'),'play') :
      action('pause',t('Pause','إيقاف مؤقت'),'pause');
    const fail = sending && !s.paused ? action('interrupt',t('Simulate disconnect','جرّب انقطاع الاتصال'),null,true) : '';
    const revoke = sending && s.route === 'direct' ? action('revoke',t('Revoke access','إلغاء الاتصال'),null,true) : '';
    let note = sending ? t('From ','من ') + from + t(' to ',' إلى ') + to : sample;
    if (s.issue === 'interrupted') note = t('Connection lost. Your last completed part is saved.','انقطع الاتصال. آخر جزء مكتمل محفوظ.');
    if (s.issue === 'reload') note = t('Saved progress. Resume when ready.','التقدّم محفوظ. استكمل عندما تكون جاهزًا.');
    if (s.phase === 'undoing' && s.fault) note = t('Health check failed. Automatic rollback started.','فشل فحص الموقع. بدأ التراجع التلقائي.');
    return `<h3 tabindex="-1">${jobs[s.phase][0]}</h3><p>${note}</p>
      <div class="meter"><div><span role="status"></span><bdi></bdi></div>
      <progress max="100" aria-label="${jobs[s.phase][0]}"></progress><small></small></div>
      ${controls(pause, fail, revoke)}`;
  }
  function progress() {
    const s = state;
    const percent = Math.floor(s.progress);
    const description = s.paused ? t('Paused','متوقف مؤقتًا') : jobs[s.phase][percent < 18 ? 1 : percent < 83 ? 2 : 3];
    if ($('.meter span').textContent !== description) $('.meter span').textContent = description;
    $('.meter bdi').textContent = number(percent)+'%';
    $('progress').value = percent;
    const mb = model.total(s).mb;
    $('.meter small').textContent = s.phase === 'sending' || s.phase === 'packing'
      ? size(Math.floor(mb * percent / 100)) + ' / ' + size(mb) : 'harbor.test';
  }

  function screen() {
    const s = state;
    if (model.active.includes(s.phase)) return progressView();
    const direct = s.route === 'direct';
    switch (s.phase) {
      case 'connect':
        return `<h3 tabindex="-1">${t('Backup verified','تم التحقق من النسخة')}</h3>
          <p>${sample} · ${size(model.total(s).mb)}</p>
          <div class="modes">${option('route','direct',t('Direct transfer','نقل مباشر'))}
            ${option('route','manual',t('Upload a copy','رفع نسخة'))}</div>
          <dl>${info(t('Source','المصدر'),from)}${info(t('Destination','الوجهة'),to)}</dl>
          <p>${direct ? t('Pair the test sites with a sample invitation.','اربط موقعي التجربة بدعوة افتراضية.') :
          t('Simulate uploading the verified ZIP. No local file is required.','حاكِ رفع الحزمة التي تم فحصها من غير اختيار ملف من جهازك.')}</p>
          ${controls(direct ? action('pair',t('Pair sites','ربط الموقعين'),'swap') : action('upload',t('Simulate upload','محاكاة الرفع'),'folder'),back())}`;
      case 'pair':
        return `<h3 tabindex="-1">${t('Compare fingerprints','قارن البصمتين')}</h3>
          <p>${t('The sample invitation was accepted. Approve only if both codes match.','تم قبول الدعوة التجريبية. وافق فقط عند تطابق الرمزين.')}</p>
          <dl>${info(from,'<bdi>CF27 8BE1</bdi>') + info(to,'<bdi>CF27 8BE1</bdi>')}</dl>
          ${controls(action('approve',t('Approve & transfer','موافقة ونقل'),'swap'),back())}`;
      case 'inspect':
        return `<h3 tabindex="-1">${t('Choose what to restore','اختَر ما تريد استرجاعه')}</h3>
          <p>${t('Package inspected. The destination is unchanged.','تم فحص الحزمة. لم تتغيّر الوجهة.')}</p>
          <dl>${info(t('URL mapping','تغيير الرابط'),from + t(' to ',' إلى ') + to)}
          ${info(t('Eligible content','المحتوى المؤهل'),t('8 of 12 tables','٨ من ١٢ جدولًا'))}
          ${info(t('Eligible images','الصور المؤهلة'),s.groups.includes('uploads') ? t('630 of 816 uploads','٦٣٠ من ٨١٦ ملفًا') : t('Media excluded','الوسائط مستبعدة'))}</dl>
          <div class="modes">${model.scopes(s).map(key => option('scope',key,areas[key])).join('')}</div>
          <p>${t('Accounts, settings, plugins and themes stay in place.','تظل الحسابات والإعدادات والإضافات والقوالب كما هي.')}</p>
          ${controls(action('prepare',t('Review restore plan','مراجعة خطة الاسترجاع'),'shield'))}`;
      case 'review':
        return `<h3 tabindex="-1">${t('Review the restore plan','راجع خطة الاسترجاع')}</h3>
          <p>${t('In the alpha, switching requires WP-CLI on an isolated test site.','الإصدار التجريبي يتطلّب WP-CLI على موقع معزول لتنفيذ الاسترجاع.')}</p>
          <dl>${checks(s.plan)}</dl>
          <label class="consent"><input type="checkbox" data-flag="fault" ${s.fault ? 'checked' : ''}>${t('Simulate a failed health check','محاكاة فشل فحص الموقع')}</label>
          <label class="consent"><input type="checkbox" data-flag="confirm">${t('I approve this simulated restore on','أوافق على محاكاة الاسترجاع على')} ${to}</label>
          ${controls(action('apply',t('Simulate restore','محاكاة الاسترجاع'),'restart'),back())}`;
      case 'done':
        return `<h3 tabindex="-1">${t('Restore complete','اكتمل الاسترجاع')}</h3>
          <p>${t('Sample checks passed for home, login and REST.','نجح الفحص التجريبي للرئيسية وتسجيل الدخول وواجهة REST.')}</p>
          <dl>${info(t('Destination','الوجهة'),to)}${checks(s.plan)}</dl>
          <p>${t('The recovery point can still undo this change.','يمكنك استعادة الحالة السابقة من نقطة الرجوع.')}</p>
          ${controls(action('undo',t('Roll back','الرجوع للحالة السابقة'),'restart'),action('reset',t('Try again','تجربة أخرى'),null,true))}`;
      case 'reverted':
        return `<h3 tabindex="-1">${s.fault ? t('Automatic rollback complete','اكتمل التراجع التلقائي') : t('Changes undone','تم التراجع')}</h3>
          <p>${s.fault ? t('The simulated health check failed. The previous copy was restored.','فشل فحص الموقع التجريبي فاستُعيدت النسخة السابقة.') :
          t('The test site is back to its previous state.','رجع الموقع التجريبي لحالته السابقة.')}</p>
          <dl>${info(t('Destination','الوجهة'),to)}${info(t('Remaining changes','التغييرات المتبقية'),number(0))}</dl>
          ${controls(action('retry',t('Review again','مراجعة جديدة'),'shield'),action('reset',t('Start over','البدء من جديد'),null,true))}`;
    }
  }

  function render(focus = true) {
    clearInterval(timer);
    const phase = state.phase;
    const changed = phase !== previousPhase;
    const toggle = document.activeElement?.dataset.value;
    previousPhase = phase;
    $('.notice').textContent = '';
    root.querySelectorAll('li').forEach((el, index) => {
      if (index === step()) el.setAttribute('aria-current','step');
      else el.removeAttribute('aria-current');
      el.classList.toggle('complete',index < step() || phase === 'done');
    });
    summary();
    $('#choose').hidden = phase !== 'choose';
    task.hidden = phase === 'choose';
    task.innerHTML = task.hidden ? '' : screen();
    if (phase === 'review') $('[data-do=apply]').disabled = !state.confirmed;
    if (model.active.includes(phase)) {
      progress();
      if (!state.paused) {
        timer = setInterval(() => {
          if (document.hidden) return;
          const next = model.change(state,'tick',phase === 'sending' ? 2 : 3);
          state = next;
          save();
          if (state.phase === phase) progress();
          else render(root.contains(document.activeElement));
        },90);
      }
    }
    if (changed && !reduced.matches && !task.hidden) {
      task.animate([{opacity:.6,transform:'translateY(6px)'},{opacity:1,transform:'translateY(0)'}],
        {duration:300,easing:'cubic-bezier(.2,.75,.24,1)'});
    }
    if (focus) {
      const next = !changed && toggle ? $(`[data-value="${toggle}"]`) :
        !changed ? $('#task .ts-button') : $('#task h3');
      (next || $('#demo-title')).focus({preventScroll:true});
      const box = root.getBoundingClientRect();
      if (box.top < -32 || box.top > window.innerHeight * .42) root.scrollIntoView({block:'start'});
    }
  }
  root.addEventListener('change', event => {
    const el = event.target;
    if (!el.matches('input')) return;
    state = model.change(state,el.dataset.flag || 'toggle',el.value);
    save();
    $('.notice').textContent = '';
    if (state.phase === 'review') {
      $('[data-flag=confirm]').checked = state.confirmed;
      $('[data-do=apply]').disabled = !state.confirmed;
    } else {
      summary();
      if (state.groups.length) $('.notice').textContent = '';
    }
  });
  root.addEventListener('click', e => {
    const button = e.target.closest('button[data-do]');
    if (!button) return;
    const key = button.dataset.do;
    if (key === 'save') return downloadRecipe();
    state = model.change(state,key,button.dataset.value);
    save();
    render();
  });
  document.querySelector('.lang').addEventListener('click', event => {
    if (state.phase !== 'choose') event.currentTarget.hash = 'demo';
  });
  window.addEventListener('pagehide', () => {clearInterval(timer);save();});
  window.addEventListener('pageshow', e => {
    if (e.persisted) {
      try { state = model.resume(JSON.parse(sessionStorage.getItem(storage))); } catch {state = model.resume(state);}
      render(false);
    }
  });
  render(false);
  $('.ts-spotlight').hidden = false;
})();
