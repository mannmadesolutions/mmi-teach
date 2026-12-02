# Changelog

## 2.3.0 — 2026-12-02

Every school job, not only teaching jobs. The owner found a WAWM "Technology Specialist" posting
open on WECAN but missing here, and asked for every job from every source (choice made the same
day: all school jobs, with a School staff role and a filter by area).

- **WECAN, all 16 position types** (was Teacher, Teacher Leader, Substitute Teachers and classroom
  aides). The other twelve held about 348 open postings in the three counties on 2026-12-02:
  coaching 139, custodial 42, other 31, therapists and pupil services 29, administrators 27,
  club advisors 19, food service 18, recreation 17, clerical 12, transportation 8, nurses 5,
  computer support 1. WECAN's bus, health and recess aides, dropped before, are now staff jobs.
  Asked for all 16 types in one search (about 3,400 postings statewide), WECAN's server runs
  past its 30-second limit on most pages and answers 403, so `Wecan::fetch()` reads two searches
  (the four teaching types, then the twelve others), each with its own count check.
- **More aides and teachers found:** WECAN aides titled "EA", "Educational Support", "Early
  Childhood Assistant" or "1:1" are aides now (the old classroom-aide filter dropped them), and
  WECAN's "Other" type holds early-childhood teachers ("Early Head Start Teacher"), so a teaching
  title there counts as teaching unless it's recreation ("Water Aerobics Instructor"). On the
  boards, titles naming only a grade ("4th Grade"), a long-term sub or a library media specialist
  are teaching jobs, and "Assistant/Associate Teacher" is an aide.
- **Not jobs, dropped from every source** (`Board::not_a_job()`): general applications,
  talent pools, student-teaching placements and internships.
- **The other boards keep every posting** (MPS, Paycom, Paycor, Lever, Breezy, iSolved) instead of
  teaching and aide titles only; iSolved's "Faculty" postings stay teaching jobs. UCC and
  Penfield also run human-services, senior, adult-day and clinic programs, so their other staff
  jobs count only at a location that names a school (`Paycom::SCHOOL_SITES_ONLY`). The Archdiocese
  page also lists parish, cemetery and charity jobs, so it keeps the Education and Teaching
  categories plus any posting whose title or place names a school or academy.
- **New role "School staff"** (`Classifier::role()`): any posting that isn't a teaching type or a
  classroom-aide title. A "Substitute Custodian" is staff, not a substitute teacher. Each staff job
  has an area (`Classifier::STAFF_AREAS`: Administration, Therapists & pupil services, Nursing &
  health, Office & clerical, Technology, Custodial & maintenance, Food service, Transportation,
  Coaching, Club & activity advisor, Recreation & child care, Other school staff) from WECAN's type,
  or from the title on other boards (`Board::staff_type()`). It's a new taxonomy `mt_area`, the
  "Staff area" filter on /jobs/, and the job card's role chip.
- **Requirements for staff jobs are the posting's own:** a degree or license it states, never a
  Wisconsin rule or an inferred license, and no routes. The fit is a new status, "Read the
  posting" (`Eligibility::POSTING`), except when the posting asks for a degree the person lacks
  ("Not this one yet"). Staff jobs don't count toward "You can apply to N now". The job card says
  "Asks for: See the posting" unless the posting names a degree or license.
- **Checklist:** references, interview, background check, physical exam and TB questionnaire,
  the three required trainings, bloodborne pathogens, I-9, tax forms and pay now list "staff" in
  `data/rules.json` (their sources already cover every school employee). Teaching credentials,
  DPI fingerprints, transcripts and MPS's sub drug test don't.
- **Copy:** the home and jobs pages and the requirements table name school staff jobs; README updated.
- **Result on 2026-12-02:** 913 open jobs (was 467): 245 teacher, 97 substitute, 150 aide and
  421 school staff, including the WAWM Technology Specialist.
- **Tests:** eligibility.php checks roles, areas, board titles, aide and "Other" titles, what
  isn't a job, the staff fit, the staff requirement list, the staff checklist and staff
  requirements.
- **Fix: the jobs page kept its first page numbers after a search or filter.** Searching for
  "Technology Specialist" showed "No jobs" with pages 1 2 3 … 24 under it, and a search with 104
  results still offered 24 pages. The Bricks pagination element was built without its AJAX option,
  so it never joined the filters and nothing redrew it. `Build\Site` now sets `ajax` on it: the
  numbers follow every search and filter, disappear when there's one page or none, and paging keeps
  the search (`/jobs/page/2/?q=substitute`). Checked in WebKit and Chromium.

## 2.2.0 — 2026-11-28

Sort the jobs list by pay or most recent.

- **Jobs page, Sort:** a Bricks sort select above the results: Most recent (default), Highest pay,
  Lowest pay. Pay sorts use the daily equivalent (`_mt_pay_day`: hourly ×7, yearly ÷180). Bricks'
  own meta sort would drop the jobs that don't post pay, 276 of 483 today; `Front::jobs_order()`
  swaps it for a LEFT JOIN so they stay, after the paid jobs. The choice is in the URL
  (`?sort=_mt_pay_day_DESC`) and combines with every filter; it's left out of the active-filter chips.
- **Fix: jobs repeated or skipped between pages.** Postings from the same day share one `post_date`,
  so "newest first" had no stable order and pages could overlap. Every order now ends with post
  date then ID.
- **Fix: filters in the URL did nothing** (`/jobs/?role=substitute-teacher` showed every job, and so
  did the footer's links). Bricks reads URL filters only once its element table is stamped version
  1.1. It stamps it on `admin_init` for an admin, but a logged-out admin-ajax request also fires
  `admin_init` and sets Bricks' 8-hour "checked" transient without doing anything, so the stamp
  never happened. `build-site --step=settings` now runs Bricks' table check as the admin.
- **Employer filter, found by place name:** "School District of New Berlin" sat under S, so the
  owner looked under N and didn't find it. The list now shows "New Berlin, School District of" (and
  "Prairie School, The"), sorted by that (`Front::employer_options()`, label only, the value is
  still the term slug). The select gets Bricks' Choices.js search; Choices' fuzzy match listed
  Burlington and Destiny for "Berlin", so `Front::employer_search()` adds a strict Fuse threshold.
  The box is styled like the other selects.
- **Tests:** the e2e flow checks the employer labels and search, the sort options, both pay sorts (URL, paid job first, nothing
  dropped), sort by URL on load, and that the role filter by URL narrows the list.

## 2.1.0 — 2026-11-26

Clearer Wisconsin license choices and how to get each one, checked against DPI's pages on 2026-11-26.

- **Check, license question:** options run from the quickest credential to the fullest. "Wisconsin
  substitute permit, now expired" is new; the long-term license now uses DPI's name ("five-year
  substitute license"); "any tier" is added to the teaching license. The hint says what to pick if
  you hold several, and links DPI's public license lookup and the licenses guide. The subjects
  question now covers expired and out-of-state licenses too.
- **New `rules.json` items:** `license_reissue` (expired Wisconsin license → reissued three-year
  provisional license, $125, ELO 3020, no coursework) and `oos_license` (out-of-state application,
  $190; reciprocity with a year or more of teaching on form PI-1613, otherwise transcripts and a
  completed program).
- **Corrected items:** an expired permit is applied for again with the same proof and no new course.
  The five-year substitute license term is confirmed on DPI's page, so its conflict note is gone, and
  the out-of-state version is listed. Stipulations list DPI's conditions: the employer couldn't find a
  licensed teacher, and the holder needs 6 credits by August 31 to renew. The teaching license now
  lists the in-state routes, including American Board.
- **Eligibility:** expired permit → `sub_permit` only. Expired license, teaching jobs →
  `license_reissue`, not "renew"; substitute jobs keep the five-year substitute license and mention the
  reissue. Out-of-state, teaching jobs → `oos_license`. Fingerprints are added to both new applications.
- **Your options cards:** each missing step links to where to start it; the full steps stay on the checklist.
- **Guide "Licenses and permits"** (was "Teaching licenses", same URL): one "you have → get → lets
  you → cost" table with anchors to each credential's details, plus the license lookup.
- **Fix: saving the check showed nothing but "Saved."** The form redirected to `/check/#your-options`,
  the page it was already on, so the browser only jumped to the anchor and never reloaded, and
  "Your options" (drawn server-side once answers exist) never appeared. The redirect now adds a fresh
  `?answers=` value, which forces a reload. The e2e test reloaded the page by hand after saving, which
  hid the bug; it now relies on the form's own redirect and saves twice.
- **Find your license in DPI's records** (check page, above the answers; `Dpi_Lookup`). You search by
  last name (first name optional) or DPI file number, and the site reads DPI's public ELO lookup for
  you: the form page, which carries the session in `;jsessionid=`, then the POST, then the results
  page. One match goes straight to the record. Several are listed with "This is me" and "View on
  DPI"; a pick must be one of the visitor's own matches (nonce plus cookie check). The record is
  shown in plain words: license kind and stage, subjects, grades, and current or expired with the
  date. Notes cover renewal in progress; revoked, suspended, denied or surrendered (ask DPI); and
  DPI's warning about licenses expiring this year. The record pre-fills the license answer, the
  subjects (DPI codes mapped through `licenses.json`) and at least a bachelor's for a teaching
  license, until the visitor saves their answers.
  - Mapping: T910 → permit; a "Substitute" stage → five-year substitute license; Aide → program
    aide; other T codes → teaching license; P/A (pupil services, administrator) aren't teaching
    licenses. "License Invalid" counts as not current, not as a problem.
  - Privacy: the name is never stored or logged. Matches sit in a 30-minute cookie, the picked
    record (file number and licenses, no name) in a one-day cookie. Limits: 20 DPI requests per
    visitor per 15 minutes (salted IP hash) and 300 per hour site-wide. The privacy page says so.
  - The license question's hint now points to this box.
- **Tests:** out-of-state, lapsed-license and expired-permit cases. DPI parser and mapping tests run
  on anonymized saved pages (`tests/fixtures/dpi/`: fictional names, file and license numbers). The
  e2e test runs a name search, a pick, the pre-fill and search-again.

## 2.0.0 — 2026-11-24

Rebuilds the site as a job search, eligibility check, checklist and application flow on Bricks,
for licensed teachers, substitutes and aides, and for people with no license or degree yet. Grounded
in ten staffing agencies' applicant flows (none shows a public checklist), a real agency
application's paper trail, and Wisconsin DPI, DHS and statute requirements.

**Phase 1 — data (no visible change yet):**
- **Aides:** WECAN's Assistant/Aide position type (5) is read too. `Board::role()` sorts every
  board's titles into teacher, aide or neither, keeping classroom aides and paraprofessionals and
  dropping bus, health-room, recess, clerical and interpreter roles. The table has a `role` column
  (DB version 5). Aide subs get an agency only when the posting names one. The old dashboard stays
  teaching-only.
- **Aide requirements:** `licenses.json` adds DPI's Special Education Program Aide license and the
  ESSA Title I paraprofessional standard, with an aide degree rule and routes.
- **`data/rules.json`:** every Wisconsin requirement between a person and a school job, each with
  why (statute or rule), time, cost and payer, where, proof, validity, what it blocks (applying vs
  the first day), a public source, check date and confidence; disputed facts carry a `conflict`.
  Nothing is collected beyond done/date/expiry; ID, tax, bank and medical items carry a warning.
- **`Profile`:** answers and checklist state in whitelisted cookies for guests, user meta for
  accounts, merged on sign-in; sample personas (`data/personas.json`) are a read-only overlay.
- **`Eligibility`:** per job, now / check / steps / later with reasons, missing items, and the
  combined time (critical path) and cost; per person, the fastest route into each role.
- **`Checklist`:** one ordered list per person or per job, including employer-only steps.
- **Tests:** `tests/eligibility.php` (fixed cases plus every open posting × every persona).

**Phase 2 — jobs as posts:**
- **`mt_job` post type** (`/job/{slug}/`) with seven filter taxonomies: role, job type, county,
  employer, subject, grade level and minimum degree. Meta carries pay (label with unit, and a
  numeric daily figure only when pay is posted), dates, apply and posting links, source, agency,
  sector, requirements and a short credential label for job cards.
- **`Jobs::sync()`** mirrors the open, in-area postings after every refresh (cross-board duplicates
  folded into one job, as on the dashboard), writing only changed posts by row hash and setting
  terms with `wp_set_object_terms` so cron runs work. Closed postings keep their post with
  `_mt_open = 0`. WP-Cron's fallback writes at most 50 per run; `wp mmi-teach sync-jobs
  [--dry-run] [--limit=<n>]` runs it by hand. First run: 482 jobs in 17 s; a second run writes 0.

**Phases 3–5 — the Bricks site (live):**
- **Theme:** Bricks 2.4.6 with a near-empty child theme (outside this repo). `wp --user=1 mmi-teach
  build-site` writes everything from `Build\Site`: palette, theme style, 87 global classes in an
  "MMI Teach" category, header, footer, job and 404 templates, 15 pages and the menu. Settings go
  first in their own process (`--step=settings`), because Bricks attaches filter hooks only when
  query filters were already on. Pages edited in the builder are skipped unless `--force`d.
  `--step=live` makes the home page the front page and drafts the old dashboard and substitute
  pages; `/vacancies/` and `/substitute/` 301 to `/jobs/` and the substitute guide.
- **Pages:** home (three steps, role cards, sample people, newest jobs); jobs (native Bricks filters
  on the job taxonomies and posted pay, fit badges, and a "jobs I can apply to now" switch applied
  through `bricks/posts/query_vars` and a cookie so filter requests keep it); job template (what
  this job needs as have/need, your fit, apply); check (six questions, routes by role); checklist
  (sections and items, each a native `<details>` with why, time, cost, payer, where, proof,
  validity, warnings and sources, and a form to mark it done with a date and expiry); join, sign
  in, reset password, my applications, account (delete everything), four guides and a privacy notice.
- **Bricks integration:** `Bricks\Tags` (`{mt_*}`, `{mt_job_*}`, `{mt_row_<field>}`),
  `Bricks\Queries` (six loop types scoped to the visitor in PHP), `Bricks\Actions` (six named form
  actions, listed in the form's Actions dropdown). Visibility uses native Bricks conditions on tags.
- **Accounts and applications:** `mt_applicant` role (no capabilities, no wp-admin, no admin bar),
  created by Bricks' registration action; guest answers merge in on sign-up and sign-in.
  `mt_application` (private, author = applicant) with statuses, a staff list in wp-admin (ID first,
  every column sorts), a status box with history, and a privacy exporter and eraser. One email to
  the applicant and one to staff per application via `wp_mail`; mail to `.invalid` addresses is
  recorded, not sent (`Mail`). Every page sends `no-store` (`Front`).

**Phase 6 — retired:** the old dashboard and substitute page (`Dashboard`, `Pathway`, `Snapshot`,
their templates, `dashboard.js`, `dashboard.css`, `pathway.js`, `data/pathway.json`, the REST
snapshot route and the visibility setting), plus helpers only they used. Settings → Teaching
Vacancies now counts open jobs and lists stale `rules.json` and agency facts. The Jobs list in
wp-admin has ID-first sortable columns. Aide titles for residential, AODA and attendance roles are
left out. README and AGENTS.md rewritten.

**Fix (same day):** the header menu showed every link twice. An interrupted build had added four
menu items pointing at no page; `wp_get_nav_menu_items()` hides such items, so the rebuild's
cleanup missed them while the menu still printed them. The builder now clears every item in the
menu (`get_objects_in_term`) before adding the links.

**Tests:** `tests/eligibility.php` (fixed cases plus all 503 open postings × 7 sample people) and
`tests/e2e/flow.js` (guest → check → jobs → checklist → join → apply → hand-off → status → persona
→ delete), passing in Chromium at 1440 px and WebKit at 390 px.

## 1.6.0 — 2026-10-22

The substitute page now runs in the order an applicant acts, remembers their answers, and
plans their applications.
- **Page order:** your situation → your cost and timeline → where to apply → your checklist,
  with the reference tables (license types, how each kind of employer works, every agency) folded
  at the end.
- **What slows this down, and how to get around it:** eight delays, each with what it costs the
  applicant, the workaround, what can't be avoided, and a source: the DPI wait, onboarding
  repeated per employer, daily jobs that are never posted, training prices, the card-only
  non-refundable fee, stricter degree rules, the 45-day cap, and pay and retirement. They live in
  data/pathway.json `delays`.
- **Where to apply:** pick counties, then the districts and schools you'd sub for, and the page
  lists the fewest applications that cover them. Each agency application names every pick it
  covers (and offers to add the agency's other districts); direct employers show their degree
  rule, WRS and an apply link; unconfirmed routes get an "Ask first" card. Built from the 45
  researched routes, every other public district in NCES's directory, and employers with open
  sub postings, with posted pay and posting counts (`Pathway::planner()`).
- **Dated checklist:** phases Today → While you train → When the certificate arrives → While DPI
  processes → When the permit arrives → Later, dated from the reader's timeline and filtered to
  their path. One task per planned application. The training comparison and the ELO steps open
  inline. Tasks and phases live in data/pathway.json `checklist`, and printing prints just the
  checklist.
- **Remembered in the browser only:** answers, picks and ticks (`mmiTeachProfile`), with a
  "Forget them" button.
- **Job board — Your fit:** with saved answers, each posting is marked You qualify, Might fit
  (with the condition: the 45-day permit cap, a license in the subject) or Not yet (with what's
  missing: a stated degree, a special-education license, a teaching license). It's a sortable
  column, a filter, a line on phone cards and a row in the detail. The license finder links
  straight to substitute jobs that fit.
- **No-store on HEAD too:** both pages send no-store on `template_redirect` instead of
  `template_include`. WordPress ends HEAD requests between those two hooks, so HEAD responses
  went out cacheable and Cloudflare's "Cache Everything" could keep them.

## 1.5.0 — 2026-10-22

Built around the applicant instead of the analyst.
- **Front page and nav:** "Become a substitute" is now the front page, and the job board moves to
  /vacancies/. The nav reads Become a substitute · Substitute jobs · Teaching jobs, and the job
  board's two tabs follow the Job type filter, including back and forward. Before, "Substitute
  jobs" never showed as current. The duplicate header toggle is gone. Old `/#kind=…` links are
  forwarded to the board.
- **Listings first:** four summary tiles replace seven, and the charts fold into a closed "Market
  overview". Seven less-used filters sit under "More filters" with a count of those set. Desktop
  listings now start above the fold.
- **Substitute tabs:** each opens by saying daily sub work is never posted publicly, and
  explains the three kinds of postings with one-click filters.
- **Phone cards:** each posting is a short card instead of 14 labeled fields. Cards drop from
  476 px to 178 px, and the substitute tab is half as long.
- **Refresh errors:** readers no longer see raw refresh errors. A plain note appears only when a
  source is more than 9 hours old.
- **CSV:** download moves to the footer.
- **WECAN:** a posting opening or closing mid-read no longer fails a refresh. Rows are
  de-duplicated by vacancy ID, and a count mismatch triggers one fresh read before giving up.

## 1.4.4 — 2026-10-21

Qualification requirements for every posting. Each posting now carries the minimum degree, the
Wisconsin DPI license areas that qualify (official title, ELO code, current and legacy grade
levels), years of experience, specializations (special-education area, bilingual language), what
to submit, and other ways in (One-Year License with Stipulations, Choice-school and charter
rules). Requirements come from the posting's own fields (WECAN Degree/Licenses/Additional
Requirements), its description (quoted), or — labeled as such — the Wisconsin rule and the
licenses a job like it normally needs. New data/licenses.json maps all 87 WECAN license names
to 66 DPI license areas with inference rules. Job board: Requirements column, "My highest
degree" and "License area" filters, a "To qualify" block in row details, CSV fields. The
substitute page's license finder links to the substitute jobs the reader qualifies for.
1.4.0–1.4.3 were same-day steps (snapshot compaction, duplicate detail rows, a WECAN description-list bug). Detail-page failures now show in the refresh log and settings screen.

## 1.3.0 — 2026-10-21

Staffing agencies. Every posting now shows which staffing agency, if any, fills it, with a
Staffing agency column, filter, row detail and CSV field on the job board. The agency comes from
the posting's own words ("Employer: Edustaff", "employed through Kelly Education") when it names
one, otherwise from the employer's researched route for that kind of sub job (marked "likely" when
it rests on an agency ad or board record); regular teaching jobs are hired directly. New
data/agencies.json lists 13 agencies active in Wisconsin K-12 (EDUStaff, Kelly Education, ESS,
Goodwill TalentBridge, Parallel Employment, Teachers On Demand, Amergis, Soliant, ProCare,
Sunbelt, Stepping Stones, Elevate K12, Proximity Learning) and the routes of 45 employers in the
three counties, each sourced. The substitute page gains an all-agencies table, and WECAN detail
reads keep a short quote wherever a description names an agency.

## 1.2.6 — 2026-10-20

New public **Become a substitute teacher** page (/substitute/): a license finder (which Wisconsin
DPI permit or license fits, training and fingerprint needs, the 45-day limit, employers that
require a bachelor's degree), a training-course comparison, the exact ELO application steps and
fees, the three ways districts hire subs (directly, EDUStaff, Kelly Education) with retirement and
process differences, a live "who's hiring subs right now" table with posted day rates, and a plan
calculator with costs, a timeline of doing employer steps during the DPI wait, and a checklist
saved in the browser. Every fact carries its source and check date (data/pathway.json); the
settings screen lists facts older than 120 days. Shared site navigation on both pages.
1.2.0–1.2.5 were same-day layout fixes (phone overflow, hidden-attribute rule).

## 1.1.0 — 2026-10-20

Pay and substitute jobs. Pay text from every board (WECAN detail pages, Breezy, Lever, iSolved) is
parsed into amounts, units and a daily equivalent (hourly × 7, annual ÷ 180), shown in a sortable Pay
column with filters (pay listed, daily/hourly, salary, minimum $/day) and a median sub pay tile.
Substitute postings get a kind — daily/on-call, building or long-term — replacing the old
"include substitutes" checkbox with a Job type filter and a Substitute jobs button. Old `#subs=1`
links still work.

## 1.0.0 — 2026-10-20

First release. Dashboard of open K-12 teaching vacancies in Milwaukee, Waukesha and Racine
counties from WECAN, Milwaukee Public Schools, the Archdiocese of Milwaukee, Paycom (Milwaukee
College Prep, UCC, Next Door, Penfield, Messmer), Paycor (HOPE), Lever (Rocketship), Breezy (Carmen)
and iSolved (Cristo Rey); NCES-based county matching; cross-board de-duplication; settings screen
for visibility and county placements; WP-CLI commands.
