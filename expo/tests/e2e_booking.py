"""Online booking on the Expo page: "Book stand" goes to EPOXY when the website could
reach EPOXY, and the page falls back to "Enquire" when it couldn't.

Run after tests/run_page.sh has built tests/out (or from it)."""
import json
import sys

from playwright.sync_api import sync_playwright

sys.path.insert(0, __import__("os").path.dirname(__file__))
import e2e_page as E  # noqa: E402

BOOKING = dict(E.REST_REAL, booking=True)
NOBOOKING = dict(E.REST_REAL, booking=False)


def open_stand(page, sid):
    page.locator("#floor-plan").scroll_into_view_if_needed()
    box = page.locator(".xp-map svg .xs[data-id='%s'] rect.st" % sid).bounding_box()
    page.mouse.click(box["x"] + box["width"] / 2, box["y"] + box["height"] / 2)
    page.wait_for_timeout(250)
    return page.locator("[data-role='details'] a.btn-primary")


def main():
    html = E.shell((E.OUT / "page-visitor-real.html").read_text())
    with sync_playwright() as pw:
        browser = pw.chromium.launch()
        for rest, bookable in ((BOOKING, True), (NOBOOKING, False)):
            ctx = browser.new_context(viewport={"width": 1440, "height": 900})
            page = ctx.new_page()
            errors = []
            page.on("pageerror", lambda e: errors.append(str(e)))
            page.route("**/*", E.router(html, rest=rest, static=rest))
            page.goto("https://test.local/expo-2027/")
            page.wait_for_function("() => window.ATFAExpo27Page && window.ATFAExpo27Page.stands()[0].status !== 'loading'")
            page.wait_for_timeout(600)
            go = open_stand(page, "S02")
            text, href = go.inner_text(), go.get_attribute("href")
            if bookable:
                E.check("booking: an available stand offers Book stand S02", "Book stand S02" in text, text)
                E.check("booking: Book goes to EPOXY with the stand", href == "https://epoxy.atfa.com.au/expo-2027?stand=S02", href)
                page.screenshot(path=str(E.OUT / "booking-desktop.png"))
            else:
                E.check("booking: EPOXY unreachable -> Enquire about S02", "Enquire about S02" in text, text)
                E.check("booking: enquiry link still goes to the form", "expo-2027-stand-enquiry" in href, href)
            E.check("booking: no JavaScript errors (%s)" % ("on" if bookable else "off"), not errors, errors)
            ctx.close()

        # Phone card
        ctx = browser.new_context(viewport={"width": 390, "height": 664}, is_mobile=True, has_touch=True, device_scale_factor=2)
        page = ctx.new_page()
        page.route("**/*", E.router(html, rest=BOOKING, static=BOOKING))
        page.goto("https://test.local/expo-2027/")
        page.wait_for_function("() => window.ATFAExpo27Page && window.ATFAExpo27Page.stands()[0].status !== 'loading'")
        page.evaluate("() => window.ATFAExpo27Page.open && window.ATFAExpo27Page.open('S02')")
        page.wait_for_timeout(600)
        go = page.locator("[data-role='exsin'] a.btn-primary")
        if go.count():
            E.check("booking: phone card says Book and goes to EPOXY", go.inner_text().strip().startswith("Book")
                    and go.get_attribute("href").endswith("expo-2027?stand=S02"), (go.inner_text(), go.get_attribute("href")))
            page.screenshot(path=str(E.OUT / "booking-phone.png"))
        else:
            E.check("booking: phone card opened", False, "no card")
        ctx.close()
        browser.close()

    failed = [r for r in E.results if not r[1]]
    for r in E.results:
        print(("PASS " if r[1] else "FAIL ") + r[0] + ("" if r[1] else "  -- " + str(r[2])[:200]))
    print("\n%d checks, %d failed" % (len(E.results), len(failed)))
    sys.exit(1 if failed else 0)


if __name__ == "__main__":
    main()
