# ATFA Flooring Awards 2027

The WordPress plugin behind atfa.com.au/awards (the 2027 awards season pages) and the notify-me signups.

- `atfa-awards-2027/` is the plugin. Install it once by uploading `dist/atfa-awards-2027.zip` in wp-admin.
- After that, every push to `main` that bumps the version shows up on the site's Plugins page as an update. Click Update now, or turn on auto-updates for the plugin and it installs itself.
- `manifest.json` is what the site checks: the version and the zip to install.

## Releasing a change

```
./build.sh 1.2.3 "What changed"
git add -A && git commit -m "v1.2.3: what changed" && git push
```

The site picks it up within about ten minutes. On the Plugins page, "Check for updates" under the plugin forces a look straight away.

Anyone who can push to this repo can change the live awards page, so keep it under ATFA's control.

## The Expo page (since 1.8.0)

The plugin also runs the ATFA Expo & Conference 2027 page at /expo-2027/ with the live Hall 5 floor plan
(it used to be a Code Snippet). Its readable source, build and tests are in `expo/`:

- `expo/src/` the page (page.html, page.css, page.js), the older floor plan (floorplan.*), the hall
  geometry (geometry.json) and the WordPress code (snippet.php).
- `expo/settings.json` the sheet link, enquiry page, PDF, page slug and photo IDs.
- `python3 expo/build.py` writes `atfa-awards-2027/includes/expo-2027.php`, which the plugin loads.
  Never edit that file by hand.

Releasing an Expo change is the same as any other: edit `expo/src`, run `python3 expo/build.py`, then
`./build.sh x.y.z "What changed"`, commit and push, and click Update now.

If the layout or prices change, run `python3 expo/tools/make_pdf.py` too: it rebuilds the stand PDF into
`atfa-awards-2027/assets/expo/`, so the PDF goes out with the release.

Tests (optional): `bash expo/tests/run_all.sh` for the PHP checks and the older plan, and
`bash expo/tests/run_page.sh` for the Expo page (PHP checks including share links, browser tests, then a
random-tapping stress test on five phone sizes). Both need PHP 8 and Python Playwright; set FONT_PKG to an
npm folder with @fontsource/barlow-condensed and @fontsource/montserrat for true-to-life screenshots.

## Category sponsorship page (since 1.10.0)

The online version of Phil's "2027 Awards Category Sponsorship" flyer, at /awards/sponsorship/. Platinum Members
see it first, each with their own access code; staff manage it under **Awards sponsorship** in wp-admin.

- `atfa-awards-2027/data/sponsorship.php` holds the offer (price, what's included, the dinner, Phil's contact, the
  season timeline, the sponsorship guide link). The categories come from `data/categories.php`, so the page always
  matches the awards pages.
- `atfa-awards-2027/includes/sponsorship.php` makes the page (a private page, child of /awards/, created the first
  time the plugin runs), decides who sees it (hidden: administrators only, the default; Platinum first look: code holders and administrators; or everyone), tracks which
  categories are available, on hold or secured, and takes requests (REST: `atfa-awards/v1/sponsorship/request`).
- `atfa-awards-2027/includes/sponsorship-admin.php` is the wp-admin screen: Categories (status and sponsor),
  Access codes (add members one per line, copy link or invitation, stop, new code), Requests (confirm or release)
  and Settings (who can see it, the date the categories go public, categories per sponsor, the EPOXY link, who gets
  requests).
- `atfa-awards-2027/views/sponsorship.php` is the page and the code screen.

Requests are booked by hand for now: each one emails Phil (copy to Nick), puts its categories on hold and emails the
member a confirmation. A request sent from a staff login is a test (only the sender gets the emails, nothing is held).
Once the categories are on EPOXY, put the link in Settings and the page sends people there instead of the form. A
category with a sponsor logo set in `data/categories.php` always shows as secured.

## Principal Partner (since 1.9.0)

Crosbe is the 2027 Principal Partner. `atfa-awards-2027/data/partner.php` holds the name, logo, link and the
short line about them, and the splash, the entries page and the Expo page all read it: a "Presented by" lockup
under each headline, a Principal Partner tile on the splash, a feature on the entries and Expo pages, and the
awards dinner bands. Crosbe also sponsors Floor of the Year (`'partner' => true` on that award in
`data/categories.php`): its logo is on the award's panel and card. Set `'public' => false` to show the partner (and
its Floor of the Year sponsorship) to logged-in staff only, with ATFA on Floor of the Year for visitors; return `null`
to take it off every page.

## Ladies Breakfast page (since 1.11.0)

The Ladies Breakfast 2027 page at /ladies-breakfast-2027/: the same blackout family as the awards and Expo pages, in
the pink of the Women's Lunch (the headline in Playfair Display, everything else in the two typefaces of the other pages), with the photos from Rippon Lea (2026) and Melbourne (2025) and a
seat reservation form. The page is created private the first time the version runs, and while it is private only the people named by
'preview' in the data file can open it (administrators only, since 1.11.5; everyone else is sent to the awards
page). Publish it in wp-admin when it is ready, and the awards and Expo pages link to it from then on (the preview
people see the links straight away).

- `atfa-awards-2027/data/breakfast.php` holds everything the page says: date, times, venue (and whether it is
  confirmed), cost, places, host, who gets reservations, the confirmed sponsors, the Gold and Silver sponsorship
  packages (prices and inclusions, modelled on the Women in Flooring Lunch at Rippon Lea), and the Media Library IDs
  of the photos.
- `atfa-awards-2027/includes/breakfast.php` makes the page, keeps it staff-only until published, takes reservations
  (REST: `atfa-awards/v1/breakfast/rsvp`), lists them under **Breakfast RSVPs** in wp-admin with a CSV export, and
  emails Cherie (copy to Nick) and the guest. Sponsorship enquiries (REST: `atfa-awards/v1/breakfast/sponsor`) are
  listed under **Breakfast RSVPs > Sponsor enquiries** and emailed to Phil (copy to Nick), with the package details
  to the enquirer. While the page is private, a reservation or enquiry from a preview login is a test (saved as [Test],
  emailed to that person only).
- `atfa-awards-2027/views/breakfast.php` is the page.
- `atfa-awards-2027/assets/img/share-card-breakfast.jpg` is its link preview card.

The photos live in the Media Library (titles "Women in Flooring Lunch 2026, Rippon Lea (…)" and "Women in Flooring
Luncheon 2025 (…)"); add or reorder IDs in the data file to change the gallery, and `hero` picks the four behind the
headline.

## The weekend page (since 1.12.0)

The ATFA Flooring Industry Weekend 2027 landing page at /weekend-2027/: the Expo & Conference, the Ladies Breakfast and the
Awards Dinner together, in the same blackout family as the other pages. It replaces the "awards coming soon" page as the front
door: once it is published, /awards forwards to it for as long as /awards still shows the coming-soon page.

- `atfa-awards-2027/data/weekend.php` holds what the page says about the weekend as a whole: the events (dates, parts of
  the day, venues, wording, and which page each links to), whether /awards forwards here, the dinner ticket link, when entries
  open, the season dates and the dinner photos. Each event's own details come from its own data: the breakfast's from
  `data/breakfast.php`, the Expo's stand count and lowest price from the Expo build (`atfa_expo27_summary()`, written by
  `expo/build.py` from `geometry.json`), the awards from `data/categories.php`, Crosbe from `data/partner.php`.
- `atfa-awards-2027/includes/weekend.php` makes the page (private, administrators only, until it is published), forwards /awards,
  hides menu links while private, works out which events this visitor sees (`atfa_wk_events()`), the calendar file
  (REST: `atfa-awards/v1/weekend/calendar`), the "The ATFA weekend" label the other pages use (`atfa_wk_label()`) and the
  staff bar.
- `atfa-awards-2027/views/weekend.php` is the page; `assets/img/share-card-weekend.jpg` its link preview card;
  `assets/img/weekend/` the 2025 awards dinner photos (2025Awards SharePoint site, Photographer > For mag).

Crosbe's Thursday open afternoon shows to staff only, marked Proposed, until Crosbe is public and the afternoon is confirmed
in the data file. Sign-ups from the page join the awards notify-me list (Awards signups), with a "Signed up for" column.


## Awards entries (since 1.16.0)

The entry form at /awards/enter/ and everything behind it. Every Enter button on the entries page goes there.

- `atfa-awards-2027/data/entries.php` holds the season dates, the eligibility period (blank until ATFA confirms it), the
  limit per category, who gets entry notices, the T&Cs link, the photo and file limits, the entry codes (RTG-27-014) and
  the words that suggest a school. The dates, the period and the notice addresses can also be set in wp-admin
  (Awards entries > Settings), which wins.
- `atfa-awards-2027/includes/entries.php` makes the page (private, under /awards/, until it is published), works out who
  is entering from the My Membership portal (`/atfa-portal/v1/me`), keeps entries as private `atfa_entry` posts, takes
  photos and files (uploads/atfa-awards-2027/entries/, one folder per entry with a random name), runs the checks and
  sends the emails. REST: `atfa-awards/v1/entries/...` (logged in, with the page's nonce).
- `atfa-awards-2027/includes/entries-admin.php` is the wp-admin screen: counts, entries by category, the list with its
  checks, each entry, status changes that email the entrant, CSV and photo ZIPs, settings.
- `atfa-awards-2027/views/enter.php` is the page (login, membership and date gates, the styles) and
  `atfa-awards-2027/assets/js/enter.js` draws the four steps, saves answers as they are typed and shrinks photos in
  the browser (3000 px, JPEG) before uploading them one at a time.

Rules: any login at a current financial member business can enter (Nick, 4 Dec 2026); the three-per-category limit
counts across the business, and the staff list flags a business with more than one entry. Staff entries are tests
(TEST-..., emailed to the staff member only, left out of the counts).


## Weekend dashboard (since 1.17.0)

A staff page at /weekend-dashboard/ with the whole weekend on one screen, in the Monday Brief look: Expo stands, awards
entries, category sponsors and the Principal Partner, the Ladies Breakfast, the key dates, and what isn't connected yet.

- `atfa-awards-2027/includes/dashboard.php` makes the page (private, on the blank canvas template, the first time 1.17.0
  runs), lets in staff only (`atfa_awards_is_staff()`: Editors, Administrators and the ATFA Staff role; logged out goes to
  the login screen, other logins to the home page), adds "Weekend dashboard" to the toolbar for staff, and works out the
  figures: `atfa_wd_stands()`, `atfa_wd_awards()`, `atfa_wd_sponsors()`, `atfa_wd_breakfast()`, `atfa_wd_dates()` and the
  heads-up sentences (`atfa_wd_heads_up()`).
- `atfa-awards-2027/views/dashboard.php` is the page: banner, five figure cards, heads-up, then tabs.
- `atfa-awards-2027/data/expo-stands.json` is every stand on the floor plan with its size and price, written by
  `expo/build.py` from `geometry.json`. Statuses and exhibitor names come from the stand sheet's Website tab, through
  the same cached read as the floor plan (`atfa_expo27_get_data()`); Refresh reads the sheet straight away.

Not connected yet, so shown as such: stand payments (the Paid column on the sheet's private Master tab), sponsorship
payments (EPOXY and Xero), dinner ticket sales (not on sale) and votes and judging (from 12 April). Test entries,
test RSVPs and test sponsorship requests are left out of every figure.
