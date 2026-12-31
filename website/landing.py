"""The product page uses the same terms and anchors as the operator guide."""
from content import questions, steps
from demo import workspace
from icons import icon as i


def formats(t, docs):
    rows = [
        ('archive', '.ssk.zip', t('Portable package', 'حزمة الموقع'), t('Selected files and all eligible InnoDB tables. Use this for transfers.', 'الملفات المختارة وكل جداول InnoDB المؤهلة. استخدمها للنقل.')),
        ('folder', '.ssk', t('File snapshot', 'نسخة الملفات'), t('Pick a plugin, a theme or a month of local media. Pause and continue later.', 'اختَر إضافة أو قالبًا أو وسائط شهر معيّن. يمكنك إيقاف النسخ واستكماله لاحقًا.')),
        ('data', '.ssdb', t('Database export', 'تصدير قاعدة البيانات'), t('Export selected tables in one session. Keep the file private.', 'صدّر جداول محدّدة في جلسة واحدة، واحتفظ بالملف في مكان خاص.')),
    ]
    options = ''.join(f'<div>{i(pic)}<div><h3>{name}</h3><p>{body}</p></div><bdi>{suffix}</bdi></div>'
                      for pic, suffix, name, body in rows)
    return f"""
<section id="features" class="spread wrap">
  <div><h2>{t('Which file do you need?', 'أي ملف تحتاج؟')}</h2>
    <p>{t('Choose the smallest export that covers your task. Check the exclusions before downloading.', 'اختَر الصيغة المناسبة لمهمتك. راجع الملفات المستبعدة قبل التنزيل.')}</p>
    <a class="line" href="{docs}#backup">{t('Compare backup options', 'دليل النسخ الاحتياطي')}</a>
  </div>
  <div class="formats">{options}</div>
</section>"""


def schedule(t, docs):
    days = (t('Mon','ن'),t('Tue','ث'),t('Wed','ر'),t('Thu','خ'),t('Fri','ج'),t('Sat','س'),t('Sun','ح'))
    grid = ''.join(f'<span>{day}</span>' + ''.join('<i></i>' for _ in range(16)) for day in days)
    return f"""
<section class="schedule wrap">
  <div>
    <h2>{t('A schedule for each backup', 'جدول مستقل لكل نسخة')}</h2>
    <p>{t('Save the database every day and copy files once a week. Local schedules run on WP-Cron, so quiet sites may need a host trigger.', 'احفظ قاعدة البيانات يوميًا وانسخ الملفات مرة في الأسبوع. تعتمد الجدولة على WP-Cron وقد تحتاج المواقع قليلة الزيارات إلى تشغيله من الاستضافة.')}</p>
    <a class="line" href="{docs}#schedule">{t('Set up a schedule', 'ضبط الجدولة')}</a>
  </div>
  <div class="calendar">
    <div class="work-title"><h3>{t('Sample schedule', 'مثال للجدولة')}</h3><small>{t('16 weeks','١٦ أسبوعًا')}</small></div>
    <div class="week" role="group" aria-label="{t('Sample frequency','اختيار التكرار التجريبي')}">
      <button data-week="daily" aria-pressed="true">{t('Daily','يوميًا')}</button>
      <button data-week="weekly" aria-pressed="false">{t('Fridays','كل جمعة')}</button>
    </div>
    <div class="heat" aria-hidden="true">{grid}</div><div class="cal-total" role="status">{t('112 scheduled runs','١١٢ عملية مجدولة')}</div>
  </div>
</section>"""


def landing(site):
    t, docs = site.t, site.docs
    heading = t('WordPress backups,<br>built to move.','نسخ ووردبريس<br>جاهزة للنقل.')
    desc = t('Choose what to back up, transfer it between sites, and verify your files offline.',
             'اختَر ما تريد نسخه، وانقله بين المواقع، وتحقّق من ملفاتك دون اتصال بالإنترنت.')
    hero = f"""
<section class="hero wrap">
  <div class="sea" aria-hidden="true"><img src="assets/sea.webp" srcset="assets/sea-small.webp 1152w, assets/sea.webp 2048w" sizes="(max-width:760px) 172vw, (max-width:1240px) 88vw, 1040px" fetchpriority="high" alt="" width="2048" height="908"></div>
  <div class="lead">
    <h1>{heading}</h1>
    <p>{desc}</p>
    <div class="cta"><a class="btn primary" href="#demo">{i('play')}{t('Try the demo','جرّب الآن')}</a>{site.button()}</div>
    <a class="version" href="{docs}#install"><bdi>v{site.version}</bdi> · {t('Free · Test sites only','مجانية · للمواقع التجريبية فقط')}</a>
  </div>
</section>"""
    journey = ''.join(f'''<details name="journey" {"open" if idx == 1 else ""}>
<summary><span>{idx}</span>{title}{i('plus')}</summary>
<div><p>{body}</p><a class="line" href="{docs}#{slug}">{action}</a></div></details>'''
                      for idx,(slug,title,body,action) in enumerate(steps(t),1))
    faq = ''.join(f'<details><summary>{q}{i("plus")}</summary><p>{a}</p></details>' for q,a in questions(t))
    lower = f"""
<section class="spread wrap" id="how"><div><h2>{t('How it works','طريقة العمل')}</h2>
<p>{t('Follow the same route in WordPress, from the original site to a private inbox.','اتّبع نفس الخطوات داخل ووردبريس، من موقعك الأول حتى صندوق الاستلام الخاص.')}</p>
<a class="line" href="{docs}#install">{t('Start with installation','ابدأ بتثبيت الإضافة')}</a></div>
<div class="flow">{journey}</div></section>
{schedule(t,docs)}
<section class="spread wrap" id="verify"><div>
<h2>{t('Check your copy offline','افحص النسخة دون اتصال')}</h2>
<p>{t('Run the free reader on your own computer. Verify the stored bytes before you start a recovery drill.','استخدم أداة القراءة المجانية على جهازك. تحقّق من البيانات المحفوظة قبل تجربة الاسترجاع.')}</p>
<a class="line" href="{docs}#verify">{t('Verification guide','دليل التحقّق')}</a></div>
<div class="command"><bdi>Python 3.10+</bdi>{site.command('python3 tools/portable.py old.ssk.zip')}
<a href="https://github.com/Bashar-Omar/siteskiff/tree/main/tools">{i('github')} {t('View tools on GitHub','الأدوات على GitHub')}</a></div></section>
<section class="recovery wrap"><div><h2>{t('Before you restore','قبل الاسترجاع')}</h2>
<p>{t('Selective recovery uses WP-CLI on an isolated test site. Review the destination and keep an independent rollback point.', 'الاسترجاع الانتقائي يتطلّب WP-CLI على موقع تجريبي معزول. راجع الوجهة واحتفظ بنقطة رجوع مستقلة.')}</p>
<a class="line" href="{docs}#inspect">{t('Read the restore guide','دليل الاسترجاع')}</a></div>
<dl><div><dt>{t('Can be replaced','يمكن استبدالها')}</dt><dd>{t('Supported content tables and local images','جداول المحتوى المدعومة والصور المحلية')}</dd></div>
<div><dt>{t('Stay in place','تبقى كما هي')}</dt><dd>{t('Users, settings, plugins and themes','المستخدمون والإعدادات والإضافات والقوالب')}</dd></div></dl></section>
<section class="spread wrap" id="faq"><div><h2>{t('Common questions','أسئلة شائعة')}</h2>
<a class="line" href="{docs}#help">{t('Troubleshooting','حل المشكلات')}</a></div>
<div>{faq}</div></section>"""
    return site.layout(hero + workspace(t, docs) + formats(t,docs) + lower,
                       t('WordPress backups and migration','نسخ ووردبريس ونقل المواقع'),desc)
