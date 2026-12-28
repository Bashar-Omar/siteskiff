"""Compare local Elementor layouts using isolated Chromium contexts. Screenshots stay in memory."""
import argparse
import io
import json
from urllib.parse import urlsplit

from PIL import Image, ImageChops
from playwright.sync_api import sync_playwright


def origin(url):
    parts = urlsplit(url)
    if parts.scheme not in ("http", "https") or parts.hostname not in ("127.0.0.1", "localhost", "::1") \
            or parts.username or parts.password or parts.query or parts.fragment:
        raise ValueError("Use a disposable loopback page without credentials or query parameters")
    return parts.scheme, parts.hostname, parts.port


def render(browser, url, width, direction):
    target = origin(url)
    context = browser.new_context(viewport={"width": width, "height": 900}, service_workers="block",
                                  reduced_motion="reduce", device_scale_factor=1)
    try:
        def local(route):
            request = route.request
            parts = urlsplit(request.url)
            if request.method == "GET" and (parts.scheme, parts.hostname, parts.port) == target \
                    and not parts.username and not parts.password:
                route.continue_()
            else:
                route.abort()
        context.route("**/*", local)
        context.route_web_socket("**/*", lambda ws: ws.close())
        page = context.new_page()
        response = page.goto(url, wait_until="load", timeout=20000)
        if not response or response.status != 200 or origin(page.url) != target:
            raise ValueError("Failed to load fixture")
        page.evaluate("(dir) => {document.documentElement.dir=dir}", direction)
        page.evaluate("() => document.fonts.ready")
        page.add_style_tag(content="*{animation:none!important;transition:none!important;caret-color:transparent}")
        boxes = page.locator(".elementor-element").evaluate_all("""nodes => nodes.map(n => {
            const b = n.getBoundingClientRect(), c = getComputedStyle(n);
            return [Math.round(b.x), Math.round(b.y), Math.round(b.width), Math.round(b.height),
                    c.fontSize, c.display, c.direction, c.visibility];
        })""")
        if not boxes:
            raise ValueError("No Elementor elements")
        overflow = page.evaluate("document.documentElement.scrollWidth > innerWidth + 1")
        if page.evaluate("document.documentElement.scrollHeight") > 12000:
            raise ValueError("Page too tall for a bounded screenshot")
        shot = page.screenshot(full_page=True, animations="disabled", timeout=15000)
        return boxes, overflow, Image.open(io.BytesIO(shot)).convert("RGB")
    finally:
        context.close()


def compare(browser, source, destination):
    cases = []
    for width in (360, 768, 1440):
        for direction in ("ltr", "rtl"):
            a, left, first = render(browser, source, width, direction)
            b, right, second = render(browser, destination, width, direction)
            changed = 100.0
            if first.size == second.size:
                channels = ImageChops.difference(first, second).split()
                diff = ImageChops.lighter(ImageChops.lighter(channels[0], channels[1]), channels[2])
                changed = 100 * sum(diff.histogram()[17:]) / (first.width * first.height)
            cases.append(dict(width=width, direction=direction, geometry=a == b, overflow=left or right,
                              changed_percent=round(changed, 4), passed=a == b and not left and not right and changed <= 0.5))
    return cases


if __name__ == "__main__":
    cli = argparse.ArgumentParser(description=__doc__)
    cli.add_argument("source")
    cli.add_argument("destination")
    cli.add_argument("--chromium")
    params = cli.parse_args()
    with sync_playwright() as client:
        browser = client.chromium.launch(executable_path=params.chromium)
        try:
            results = compare(browser, params.source, params.destination)
            print(json.dumps(results))
            raise SystemExit(0 if all(row["passed"] for row in results) else 1)
        finally:
            browser.close()
