"""Static controls and accessible data display for the browser rehearsal."""
from icons import icon


def workspace(t, docs):
    labels = [t('Backup', 'النسخ'), t('Transfer', 'النقل'), t('Restore', 'الاسترجاع')]
    trail = ''.join(f'<li><span>{icon(pic)}</span>{label}</li>'
                    for pic, label in zip(('archive', 'swap', 'restart'), labels))
    rows = [
        ('uploads', 'folder', t('Media uploads', 'الوسائط'), '1.24 GB'),
        ('database', 'data', t('Database', 'قاعدة البيانات'), '156 MB'),
        ('plugins', 'plugin', t('Plugins', 'الإضافات'), '312 MB'),
        ('themes', 'brush', t('Themes', 'القوالب'), '96 MB'),
    ]
    def localized(amount):
        return t(amount, amount.translate(str.maketrans('0123456789.', '٠١٢٣٤٥٦٧٨٩٫')))

    choices = ''.join(f"""
<label class="row {key}">
  <input type="checkbox" value="{key}" {"checked" if key != "themes" else ""}
         {"disabled" if key == "database" else ""}>
  <span class="file-icon">{icon(pic)}</span>{label}
  {f'<small>{t("Always included","مضمّنة دائمًا")}</small>' if key == 'database' else ''}
  <bdi dir="ltr">{localized(amount)}</bdi>
</label>""" for key, pic, label, amount in rows)
    icons = ''.join(f'<template id="icon-{key}">{icon(key)}</template>'
                    for key in ('archive', 'play', 'swap', 'pause', 'check', 'restart', 'shield', 'folder', 'lock'))
    return f"""
<section id="demo" class="demo wrap" aria-labelledby="demo-title">
  <div class="demo-head">
    <h2 id="demo-title" tabindex="-1">{t('Interactive demo','تجربة تفاعلية')}</h2>
    <ol>{trail}</ol>
    <button class="quiet" data-do="reset">{icon('restart')}{t('Reset','إعادة البدء')}</button>
  </div>
  <p class="privacy">{t('A simulated move between two sample sites. Your WordPress site stays untouched.',
       'محاكاة بين موقعين افتراضيين. لا تتصل التجربة بموقعك ولا تغيّر أي بيانات فيه.')}</p>
  <noscript><a class="line" href="{docs}#backup">{t('Enable JavaScript to run the demo, or open the guides.', 'فعّل جافاسكربت لتشغيل التجربة أو افتح الدليل.')}</a></noscript>
  <div class="ts-spotlight" hidden>
    <div class="work">
      <section id="choose">
        <div class="work-title"><h3 class="ts-title">{t('Choose what to back up','اختَر ما تريد نسخه')}</h3>
          <button class="quiet" data-do="save">{icon("download")}{t('Save recipe','حفظ الاختيارات')}</button>
        </div>
        <fieldset><legend class="sr">{t('Backup contents','محتوى النسخة')}</legend>{choices}</fieldset>
        <div class="controls">
          <button class="btn ts-button" data-do="pack">{icon("archive")}{t('Start backup','ابدأ النسخ')}</button>
          <a class="plain" href="{docs}#backup">{t('How recipes work','استخدام ملف الاختيارات')}</a>
        </div>
      </section>
      <section id="task" hidden></section>
      <p role="status" class="notice"></p>
    </div>
    <aside class="detail" aria-label="{t('Package summary','ملخص الحزمة')}">
      <div class="summary-top"><span>{t('Backup size','حجم النسخة')}</span><bdi>atlas.test</bdi></div>
      <div class="gauge" aria-live="polite" aria-atomic="true">
        <svg viewBox="0 0 240 122" aria-hidden="true">
          <path id="arc" d="M14 117a106 106 0 0 1 212 0" pathLength="100"/>
          {''.join(f'<use href="#arc" class="{key}"/>' for key, *_ in rows)}
        </svg>
        <div><bdi class="size">1.71 GB</bdi><small class="count"></small></div>
      </div>
      <div class="facts"><div><bdi id="files"></bdi>{t("Files","ملفات")}</div>
        <div><bdi>{localized('12')}</bdi>{t("Tables","جداول")}</div>
        <div><bdi>.ssk.zip</bdi>{t("Format","الصيغة")}</div>
      </div>
    </aside>
    <aside class="compare" hidden aria-label="{t('Destination preview','معاينة الوجهة')}"></aside>
  </div>
  {icons}
</section>"""
