"""Render the two locales from the same semantic components."""
from html import escape
from icons import icon as i
from content import articles, questions, steps

REPO = 'https://github.com/Bashar-Omar/siteskiff'


class Site:
    def __init__(self, ar, version, download):
        self.ar, self.version, self.download = ar, version, download
        self.home, self.docs = ('ar.html', 'docs-ar.html') if ar else ('index.html', 'docs.html')

    def t(self, en, ar):
        return ar if self.ar else en

    def logo(self):
        return f'<a href="{self.home}" class="logo" dir="ltr"><img src="assets/mark.svg" alt="" width="74" height="46">SiteSkiff</a>'

    def button(self):
        return f'<a class="btn blue" download href="{self.download}">{i("download")}{self.t("Download plugin","تحميل الإضافة")}</a>'

    def layout(self, page, title, desc, guide=False):
        t = self.t
        other = t('docs-ar.html','docs.html') if guide else t('ar.html','index.html')
        root = self.home if guide else ''
        links = [(root+'#features', t('Features','المميزات')),
                 (root+'#how', t('How it works','طريقة العمل')),
                 (self.docs, t('Docs','الدليل')), (root+'#faq', t('FAQ','أسئلة شائعة'))]
        nav = ''.join(f'<a href="{url}">{label}</a>' for url,label in links)
        return f"""<!doctype html>
<html lang="{t('en','ar')}" dir="{t('ltr','rtl')}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{title} · SiteSkiff</title>
<meta name="description" content="{desc}">
<meta name="theme-color" content="#eef7ff">
<meta property="og:title" content="{title} · SiteSkiff">
<meta property="og:description" content="{desc}">
<meta property="og:type" content="website">
<link rel="alternate" hreflang="{t('ar','en')}" href="{other}">
<link rel="icon" href="assets/mark.svg" type="image/svg+xml">
<link rel="preload" href="assets/fonts/{t('manrope','beiruti')}.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="assets/site.css">
<script defer src="assets/site.js"></script>
</head>
<body class="{'reader' if guide else 'front'}">
<a class="skip" href="#main">{t('Skip to content','انتقل إلى المحتوى')}</a>
<header class="wrap top">
{self.logo()}
<nav id="nav" aria-label="{t('Main','التنقل الرئيسي')}">{nav}</nav>
<div class="actions">
<a class="lang" href="{other}" lang="{t('ar','en')}" dir="{t('rtl','ltr')}">{i('globe')}{t('العربية','English')}</a>
<a class="git" href="{REPO}" aria-label="GitHub">{i('github')}<span>GitHub</span></a>
<button hidden class="toggle" aria-label="{t('Menu','القائمة')}" aria-controls="nav" aria-expanded="false">{i('menu')}{i('close')}</button>
</div></header>
<main id="main">{page}</main>
<footer class="wrap">
<div>{self.logo()}<p>{t('Free and open source','مجانية ومفتوحة المصدر')} · <a href="{REPO}/blob/main/LICENSE" dir="ltr">GPL-2.0+</a></p></div>
<div><a href="{self.docs}">{t('Documentation','دليل الاستخدام')}</a>
<a href="{REPO}/blob/main/CHANGELOG.md">{t('Changelog','سجل التحديثات')}</a>
<a href="{REPO}/blob/main/SECURITY.md">{t('Security','الأمان')}</a>
<a href="{REPO}/blob/main/CONTRIBUTING.md">{t('Contribute','المساهمة')}</a></div>
</footer></body></html>"""

    def landing(self):
        t = self.t
        desc = t('Choose what to back up, transfer it between sites, and verify your files offline.',
                 'اختَر ما تريد نسخه، وانقله بين المواقع، وتحقّق من ملفاتك دون اتصال بالإنترنت.')
        heading = t('WordPress backups,<br>built to <em>move</em>.','نسخ ووردبريس<br>جاهزة <em>للنقل</em>.')
        hero = f"""
<section class="hero">
<div class="sea" aria-hidden="true"><img src="assets/sea.webp" srcset="assets/sea-small.webp 1152w, assets/sea.webp 2048w" sizes="(max-width: 760px) 177vw, 100vw" fetchpriority="high" alt="" width="2048" height="908"></div>
<div class="wrap lead">
<h1>{heading}</h1>
<p>{desc}</p>
<div class="cta">{self.button()}<a class="btn" href="{self.docs}">{i('book')}{t('Read the docs','دليل الاستخدام')}</a></div>
<a class="version" href="{self.docs}#install"><bdi>v{self.version}</bdi> · {t('Test sites only','للمواقع التجريبية فقط')}</a>
</div></section>"""
        journey = ''.join(f'''<details name="journey" {"open" if idx == 1 else ""}>
<summary><span>{idx}</span>{heading}{i('plus')}</summary>
<div><p>{body}</p><a class="line" href="{self.docs}#{slug}">{action} {i('arrow')}</a></div></details>'''
                          for idx,(slug,heading,body,action) in enumerate(steps(t),1))
        faq = ''.join(f'<details><summary>{q}{i("plus")}</summary><p>{a}</p></details>' for q,a in questions(t))
        lower = f"""
<section class="section wrap" id="how"><div><h2>{t('How it works','طريقة العمل')}</h2>
<p>{t('Follow a backup from your WordPress dashboard to a second test site.','تتبّع النسخة من لوحة تحكم ووردبريس حتى وصولها إلى موقع تجريبي آخر.')}</p>
<a class="line" href="{self.docs}#install">{t('Start with installation','ابدأ بتثبيت الإضافة')} {i('arrow')}</a></div>
<div class="flow">{journey}</div></section>
<section class="open-source"><div class="wrap">
<div><h2>{t('Your backup opens offline.','افحص نسختك دون اتصال.')}</h2>
<p>{t('Read the archive on your computer with the free Python tools in the repository. Check every part before moving on to a restore.','اقرأ الحزمة على جهازك بأدوات بايثون المجانية المتاحة في المستودع. افحص كل جزء قبل البدء في الاسترجاع.')}</p>
<a class="line" href="{self.docs}#verify">{t('Verification guide','دليل التحقّق')} {i('arrow')}</a></div>
<div class="command"><bdi>Python 3.10+</bdi>{self.command("python3 tools/portable.py old.ssk.zip")}
<a href="{REPO}/tree/main/tools">{i('github')} {t('View tools on GitHub','الأدوات على GitHub')}</a></div>
</div></section>
<section class="section wrap" id="faq"><div><h2>{t('Common questions','أسئلة شائعة')}</h2>
<a class="line" href="{self.docs}#help">{t('Troubleshooting','حل المشكلات')} {i('arrow')}</a></div>
<div>{faq}</div></section>"""
        return self.layout(hero + self.selector() + lower, t('WordPress backups and migration','نسخ ووردبريس ونقل المواقع'), desc)

    def selector(self):
        t = self.t
        rows = [
            ('uploads', 'folder', 1240, t('Media uploads','الوسائط'), t('Images, videos and local uploads','الصور والفيديو والملفات المحلية')),
            ('database', 'data', 156, t('Database','قاعدة البيانات'), t('All eligible tables, always included','كل الجداول المؤهلة مضمّنة دائمًا')),
            ('plugins', 'plugin', 312, t('Plugins','الإضافات'), t('Installed plugin folders','مجلدات الإضافات المثبّتة')),
            ('themes', 'brush', 96, t('Themes','القوالب'), t('Active and inactive themes','القوالب النشطة وغير النشطة')),
        ]
        choices = ''.join(f"""
<label><input type="checkbox" value="{key}" data-size="{amount}" {"checked" if key != "themes" else ""} {"disabled" if key == "database" else ""}>
<span class="type">{i(pic)}</span><span><strong>{name}</strong><small>{description}</small></span>
<bdi>{'1.24 GB' if amount == 1240 else str(amount)+' MB'}</bdi></label>""" for key,pic,amount,name,description in rows)
        return f"""
<section id="features" class="chooser" aria-labelledby="choose">
<div class="explain"><h2 id="choose">{t('Choose what to back up','اختَر ما تريد نسخه')}</h2>
<p>{t('Try this sample site. Change the selection to see the size, then save your choices for SiteSkiff.','جرّب تغيير المكوّنات على هذا الموقع الافتراضي لمعرفة الحجم، ثم احفظ اختياراتك لاستخدامها في الإضافة.')}</p>
<a class="line" href="{self.docs}#backup">{t('How to load a recipe','طريقة استيراد الاختيارات')} {i('arrow')}</a></div>
<fieldset><legend class="sr">{t('Sample backup contents','مثال لمحتويات النسخة')}</legend>{choices}</fieldset>
<div class="outcome"><div class="result" role="status">
<h3>{t('Selected','اختياراتك')}</h3><span class="count">{t('3 items','٣ مكوّنات')}</span>
<bdi class="size">1.71 GB</bdi><span>{t('Estimated backup size','حجم النسخة التقديري')}</span></div>
<button hidden class="save">{i('download')}{t('Save recipe','حفظ الاختيارات')}</button>
<small aria-live="polite" class="notice"></small>
<noscript>{t('Enable JavaScript to change this example and save a recipe.','فعّل جافاسكربت لتعديل المثال وحفظ اختياراتك.')}</noscript></div>
</section>"""

    def command(self, text):
        return f'<div class="snippet"><code dir="ltr">{escape(text)}</code><button hidden class="copy" aria-label="{self.t("Copy command","نسخ الأمر")}">{i("copy")}</button><span role="status"></span></div>'

    def guide(self):
        t = self.t
        nav, body = [], []
        for slug, title, summary, items, source in articles(t):
            nav.append(f'<a href="#{slug}">{title}</a>')
            blocks = ''.join(self.command(s[1:]) if s.startswith('$') else f'<p>{s}</p>' for s in items)
            body.append(f'''<article id="{slug}"><h2>{title}</h2><p class="summary">{summary}</p>{blocks}
<a class="line" href="{REPO}/blob/main/docs/{source}.md">{t("Technical reference","المرجع التقني بالإنجليزية")} {i("arrow")}</a></article>''')
        content = f"""
<div class="manual wrap">
<aside><label for="search">{t("Search guides","البحث في الدليل")}</label>
<div class="search">{i('search')}<input type="search" id="search" placeholder="{t('Search guides','ابحث في الدليل')}" autocomplete="off"></div>
<nav aria-label="{t('Documentation','الدليل')}">{''.join(nav)}</nav>
<a class="checksum" href="{self.download}.sha256" download>{t('Download ZIP checksum','تنزيل بصمة ملف التثبيت')} <bdi>SHA-256</bdi></a></aside>
<div><h1>{t("Documentation","دليل الاستخدام")}</h1>
<p class="hint"><bdi>SiteSkiff {self.version}</bdi> · {t("Use a disposable WordPress site with sample data. Keep a separate, tested backup.","استخدم موقع ووردبريس تجريبيًا ببيانات وهمية. احتفظ بنسخة مستقلة اختبرت استرجاعها.")}</p>
{self.button()}
<p class="matches" role="status"></p>
{''.join(body)}</div></div>"""
        return self.layout(content,t('Documentation','دليل الاستخدام'),t('Install SiteSkiff, build your first portable archive and verify it offline.','ثبّت الإضافة وأنشئ أول حزمة لموقعك وتحقّق منها دون اتصال.'),True)
