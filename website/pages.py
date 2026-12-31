"""Render the two locales from the same semantic components."""
from html import escape
from icons import icon as i
from content import articles
from landing import landing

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
        return f'<a class="btn download" download href="{self.download}">{i("download")}{self.t("Download plugin","تحميل الإضافة")}</a>'

    def layout(self, page, title, desc, guide=False):
        t = self.t
        other = t('docs-ar.html','docs.html') if guide else t('ar.html','index.html')
        root = self.home if guide else ''
        links = [(root+'#demo', t('Live demo','جرّب الإضافة')),
                 (root+'#features', t('Features','المميزات')),
                 (root+'#how', t('How it works','طريقة العمل')),
                 (self.docs, t('Docs','الدليل')), (root+'#faq', t('FAQ','أسئلة شائعة'))]
        nav = ''.join(f'<a href="{url}">{label}</a>' for url,label in links)
        scripts = '' if guide else '<script defer src="assets/demo-model.js"></script><script defer src="assets/demo.js"></script>'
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
<link rel="stylesheet" href="assets/fonts/public-sans/font.css">
<link rel="stylesheet" href="assets/site.css">
<link rel="stylesheet" href="assets/workspace.css">
<script defer src="assets/site.js"></script>{scripts}
</head>
<body class="{'reader' if guide else 'front'}">
<a class="skip" href="#main">{t('Skip to content','انتقل إلى المحتوى')}</a>
<header class="wrap top">
{self.logo()}
<nav id="nav" aria-label="{t('Main','التنقل الرئيسي')}">{nav}</nav>
<div class="actions">
<a class="lang" href="{other}" lang="{t('ar','en')}" dir="{t('rtl','ltr')}">{i('globe')}{t('العربية','English')}</a>
<a class="git" href="{REPO}" aria-label="GitHub" dir="ltr">{i('github')}<span>GitHub</span></a>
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
        return landing(self)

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
