<div align="center">

# Tertiary Courses LMS (ai-mms)

[![OpenMage](https://img.shields.io/badge/OpenMage-LTS%20v20.12.0-f46f25)](https://www.openmage.org/)
[![PHP](https://img.shields.io/badge/PHP-8.2-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![MySQL](https://img.shields.io/badge/MySQL-5.7-4479A1?logo=mysql&logoColor=white)](https://www.mysql.com/)
[![Apache](https://img.shields.io/badge/Apache-2.4-D22128?logo=apache&logoColor=white)](https://httpd.apache.org/)
[![Docker](https://img.shields.io/badge/Docker-Compose-2496ED?logo=docker&logoColor=white)](https://www.docker.com/)
[![Deploy](https://img.shields.io/badge/Deploy-Coolify-8b5cf6)](https://coolify.io/)

**An end-to-end, full-fledged Learning Management System for instructor-led, funded training — run as a franchise.**

[Live Site](https://www.tertiarycourses.com.sg/) · [Report Bug](https://github.com/alfredang/ai-mms/issues) · [Request Feature](https://github.com/alfredang/ai-mms/issues)

</div>

## Screenshot

![Screenshot](screenshot.png)

## Admin Guide

Step-by-step, screenshot-driven guides for running the LMS from the admin
panel — see **[docs/admin-guide/](docs/admin-guide/)**:

- [Admin guide index](docs/admin-guide/README.md) — logging in, managing the store
- [Changing a course fee](docs/admin-guide/changing-course-fees.md)
- [Changing the currency conversion rate](docs/admin-guide/changing-currency-conversion.md)

Country catalogue maintenance: [Malaysia and Ghana Course Info updates](docs/partner-course-info.md).

## About

**Tertiary Courses LMS** is a complete, production-grade course-registration and learning-management platform built on OpenMage 1.x (Magento 1 LTS) and customised for **Tertiary Infotech Academy**. Every product is a *course* (instructor-led trainings, workshops, certifications) — there is no physical inventory or shipping. The storefront *is* the course-registration portal, and the admin panel is rebranded as a Training Management System for instructors and operations staff.

This system runs as a **franchise model**:

- 📚 **Courseware is supplied and supported by Tertiary Courses Singapore.** Franchisees plug into a ready-made catalogue of WSQ / IBF / SkillsFuture-aligned courses — they don't have to author content from scratch.
- 🛠️ **Each franchise partner hosts their own server.** The **same codebase** (this repo) is deployed to every partner's own server + database — **one store per website**, fully independent (own domain, currency, language, pricing, funding hooks). No shared multi-store install, no shared catalogue, no cross-site redirects.
- 🌏 **Live partner sites:** 🇸🇬 `tertiarycourses.com.sg` · 🇲🇾 `tertiarycourses.com.my` · 🇬🇭 `tertiarycourses.com.gh`. The SG storefront footer lists the franchisees under **Training Franchisee** (migration 1898).

> ### 🤝 Become a franchise partner
> Want to run an AI-powered future-tech training academy in your country — with a ready-made WSQ / IBF / SkillsFuture-aligned catalogue and this LMS set up on your own server?
> **[👉 Apply to become a franchise partner](https://www.tertiarycourses.com.sg/franchising-application.html)** — fill in the application form on the website and our team will be in touch.

### Key Features

| Feature | Description |
|---------|-------------|
| 🎓 **Course = Product** | Catalogue of instructor-led / live-online / hybrid courses — no stock, weight, or shipping. |
| 🌐 **Franchise model** | Same codebase deployed to each partner's own server — **one store per website** (SG, MY, GH), each fully independent (own domain, currency, language, pricing). |
| 💰 **Funding & subsidy hooks** | SG SkillsFuture Credit / WSQ / IBF, MY HRDC — funding tiers (Baseline, MCES) auto-calculated. On WSQ courses the funding card is **checkbox-driven**: six Edit Course checkboxes (WSQ/CASL, MCES/SME, SFEC, UTAP, PSEA, Absentee Payroll) write the funding badge tags, and the card renders canonical per-scheme copy with SkillsFuture links generated from the course's own code. Every WSQ course page shows its SSG **Funding Validity** window (seeded from the TPG master list, editable per course in the admin General tab). The funding card's scheme links are proper buttons (SFC / Enhanced SFEC / UTAP / PSEA); the **Enhanced SFEC** section says eligible companies have $10,000 to offset the nett fee after subsidies (GST not included), with **Submit Enhanced SFEC Claim** (the course's OurWorkforce page) and **How to Claim Enhanced SFEC** (`sfec.html`) buttons, and learners submit their filled PSEA withdrawal form on `/psea-submission/` and their SkillsFuture Credit claim ID and screenshot on `/sfc-submission/` (the SFC section's **Submit SFC Evidence** button, beside **Submit SFC Claim**); each is emailed To the Finance team with the file attached and saved in the PSEA or SFC folder of sales@'s Google Drive (no DB record). WSQ and CASL course pages also show **Direct Application on SkillsFuture Portal** under Register Your Interest. The Course Info tab of a funded course explains **How to Reschedule Your Class**, **How to Withdraw from the Course**, **How to Request a Refund** and the **Assessment Appeal Process**; the Candidate Appeal Form is an internal form at `/appeal/?course=<code>` (no Google Form on any site), saved in `mmd_appeal_lead`, emailed To the Finance team, Cc the Operations team, and saved in the LMS (`POST /api/external/assessment-appeal`, hourly retry). Beyond the government schemes, courses can also carry a **Free AI Subscription** perk badge — one tag drives both the storefront pill under the course title and a promotional "6 Months Free AI Subscription" card rendered directly above the WSQ Funding card, so the two can never drift apart. SEO guide pages walk learners through each journey — How to Register a WSQ Course, How to Register an IBF Course (both linked from the Enquiries mega-menu's **Learner Support** column, whose every link opens a page or an internal form, never a Google Form), How to Claim SkillsFuture Credit and How to Download SWDA SOA — each with step-by-step cards, FAQs and HowTo/FAQPage structured data. |
| 📋 **Course-page section cards** | Six per-course CMS block sections — Learning Outcomes, Brochure, Skills Framework, Certification, About IBF Certification, Funding — render as styled cards on every course page (block-first, with regex fallback from the description) and are edited per course in the Course Details tab. Partner-accreditation (ATC) cards — Microsoft Learning Partner, CompTIA, Linux Foundation, Autodesk ATC, Pearson VUE, Kryterion, PSI — render in the left column after the Certification card, followed by the Certification Exam venue card, driven by multi-select Edit Course checkboxes (`atc_partners` attribute) with canonical per-partner copy. An optional **Disclaimer** card (block `course_<SKU>_disclaimer`, Edit Course → Disclaimer) sits in the left column under Course Brochure for course-specific notices, such as a third-party subscription the course fee does not cover; an empty block hides it. |
| 🧾 **Pro Forma Invoices** | On-demand, self-sponsored SkillsFuture-claim pro formas with GST settled on the pre-subsidy list price. |
| 🏫 **Automatic class formation** | Orders materialise into classes & rosters out-of-band via cron — the storefront HTTP path stays untouched. |
| 📅 **Class calendars** | Role-aware **Trainer / Learner / Admin Calendar** (FullCalendar, same look as ai-lms-tms): Day / Week / Month views, **Add to Google Calendar** / **Apple or Outlook** / **Copy ICS link** (a signed, read-only subscription feed of the classes on the page), status, trainer and search filters, a month / year quick-jump on the title, Singapore public holidays, and a click on a class opening its course, class, session and learner details with **Go to Class**. Trainers see their own confirmed classes (clashes outlined in red), learners the classes they're enrolled in, and admins every class as Confirmed / Pending / Cancelled; a class with no registered learner is left out. Opening a class (**My Classes**) shows a **Course Details** card (title, code, course type WSQ / IBF / CASL / Non-WSQ, schedule, duration) and a **Class Details** card (run ID, start / end date, class type, status, trainer) beside the class content (e-attendance, announcements, slides, software download, lesson, certificate); in **Announcements** the class's trainer posts messages and documents (max 50 MB, stored on Cloudflare R2) that every enrolled learner reads on the same page; the content column fills the remaining width and stays side by side with the sidebar expanded, stacking only on narrow screens / phones. |
| 🔎 **Browse Courses (learners)** | The learner sidebar's **Browse Courses** page (`adminhtml/browsecourses`, replaced the sidebar's My Profile link, which stays in the avatar menu) lists every active course on the site as an expandable list with keyword search (title, course code, SEO keywords). Each row shows the cover, title, code, duration, next date and a one-tap **Favourite** button; tapping it opens the details: every upcoming schedule date and a **Register on Course Page** link. Funded courses (SG `TGS-`) add the same funding pills as the website (WSQ / CASL / SFC / PSEA / UTAP / SFEC / Free AI Subscription, or *Funding Expired, Renewal Pending*), the funding validity period and, for WSQ / CASL, the **Direct Application** link to MySkillsFuture. Learners star favourites (`mmd_learner_favourite_course`, migration 1978; the same list the TC LMS apps read and write through `/mobileapi/learner/favourites` and `/mobileapi/learner/favourite`) and filter by All / Favourites / Started / Attended, with KPI tiles for courses started, courses attended and favourites. On SG a course-type filter (All / Funded / Non-funded) defaults to Non-funded. Same code on SG, MY and GH. |
| 🎥 **Virtual Class Link + Google Calendar (one way)** | Each class carries its own Zoom / Google Meet link (`course_runs.virtual_link`, set on Create New Class or via the Agent API), shown to its trainer and learners on the **Virtual Class Link** card. Once a non-WSQ (C-prefix) class is Confirmed (learners and a trainer who accepted), it is written to the site's Google Calendar at once, and again whenever a learner registers or the class is edited (no cron; the class page has a **Sync to Google Calendar** button as the manual fallback): one non-recurring event per class day (an existing event for the class is reused, never duplicated), a Google Meet link whatever the class type when the class has none, the same Meet on every day's event, and every registered learner and the trainer added as guests, without any email from Google. It is one way: nothing on Google Calendar is read back into a class or roster, and WSQ / CASL / IBF classes are written by ai-lms-tms. Runs per site through the domain-wide-delegated service account; inert on a site without the key. Each event carries the class facts in its description (course title, course code, class ID as the course run ID, dates, time, mode, venue, trainer, Google Meet link), a multi-day class has one event per day sharing one Meet room, and the class's trainer is made **co-host** of that room through the Google Meet REST API (needs the `meetings.space.settings` scope delegated to the service account; until then the sync log says `co-host not set`). |
| 💬 **Class WhatsApp Group** | Each class can carry a WhatsApp group invite link (`course_runs.whatsapp_group_link`, migration 1980). The class page shows a **WhatsApp Group** card right after the Virtual Class Link: the class trainer and staff add, edit or remove the link and show its QR full screen; enrolled learners get a **Join WhatsApp Group** button and the QR. In the class's first session only (Day 1, usually the morning), the QR check-in success page shows **Join WhatsApp Group**, and the Take Attendance QR shows the group QR beside the check-in QR. |
| 🤝 **Affiliate Marketing** | Marketing → Affiliate Marketing (`adminhtml/affiliate`, migration 1979). Each affiliate gets a link `/affiliate-<code>` that sets a 90-day cookie; carts from that visitor are tied to the affiliate, and a cron every 15 minutes turns their orders into referrals (one per course). A referral earns its commission once the learner attends the class (certificate issued, or attendance over the certificate threshold; TGS- courses are marked attended by an admin). Payouts settle every attended referral. Affiliates sign in at `/affiliate/account` with an emailed 6-digit code to see their referred learners and payout history. |
| 🧰 **Classroom & AI tools** | Sidebar tool launcher on the LMS dashboard — 18 groups (Ed Tools, Project Mgt, Problem Solving, Cyber Security, Finance, HR, Data Analytics, ML, Statistical, DOE, SPC, Sustainability, Networking, Blockchain, Quantum, GenAI, Agentic AI, Virtual) — identical for trainers and learners. |
| 🎬 **Artefacts tab** | Course pages have an **Artefacts** tab right after Course Info, showing sample work made in the course (e.g. an embedded YouTube Short), stored as HTML in the `artefacts` product attribute (migration 1924). Every course-page tab (Course Details, Course Info, Artefacts, Job Roles, Trainers, Review…) now appears only when it has real content; empty tabs are hidden. |
| 🎓 **Practice exams** | Certification courses can be linked to a practice exam on exams.tertiaryinfotech.com (Edit Course → Lesson Details → Course Settings → **Practice Exam** toggle). The class page then shows a collapsible **Practice Exam** section for the class's trainer and staff roles: register the whole roster plus the trainer in one click, see each person's register date and sign-in status, or open a **Self-Register** QR code that learners scan to register themselves (the magnifier in its top bar zooms the QR to fill the screen). A QR check-in registers the learner for the practice exam automatically (no second form); the self-register form is only the fallback if the exams site cannot be reached. |
| 🧪 **Lab Simulator link** | A course can carry a hosted lab simulator (e.g. a GitHub Pages exam/lab simulator): Developers set **Lab Simulator URL** in Edit Course → Courseware (`course_courseware.lab_simulator_url`, migration 1939). When set, a **Lab Simulator** tile appears in the Courseware section for Developers, Trainers and Learners, and in the learner app's class materials (TC LMS SG/MY/GH); when empty it is hidden. Set on SG for C437 and TGS-2026061312 (Claude Certified Architect). |
| 📝 **Practice Exam link** | Developers set **Practice Exam URL** in Edit Course → Courseware, right after Lab Simulator URL (`course_courseware.practice_exam_url`, migration 1941). When set, a **Practice Exam** tile appears after Lab Simulator in the Courseware section for Developers, Trainers and Learners, and in the learner app's class materials; when empty it is hidden. Separate from the MMD_PracticeExam toggle (exams.tertiaryinfotech.com registration on the class page). |
| 📚 **Lesson builder and quizzes** | Developers build a course's Lesson in Edit Course → Lesson Details: topics, sub topics, and under each sub topic **URL Link**, **Embed Video** (YouTube) and **Quiz** (up to 15 questions, 2 to 4 options, optional AI-drafted questions). Quizzes written on the WSQ LMS (lms-tms.tertiaryinfotech.com) are copied to the matching WSQ course and to its non-WSQ twin courses on SG, MY and GH with the `lms-lesson-quiz` skill's `tms_to_mms_quiz_port.py`. On the class page a trainer plays a video in place or full screen, shows a quiz's **QR code** full screen with a live count of learners who finished, and opens **Results**. Learners scan the QR code (or press **Take Quiz**), sign in with an emailed code or their password, and their score is recorded; the learner apps use the same quiz API. The public course page shows the topics and sub topics only. |
| 📝 **Course feedback → Reviews** | QR-linked per-class feedback form (customisable via the Course Reviews → Form Builder) whose submissions save into the Magento review system as course reviews with per-question star ratings, held unpublished until the class has ended (Learning Outcome / Trainer Quality / Training Environment), browsable per course in the editor's Course Review tab with expandable full messages. Trainers show the QR from the **Course Feedback** section on their class page — a zoom icon (or clicking the QR) opens it full-window for projecting, centred, and Ctrl/Cmd + grows it to fill the screen; the form auto-fills the course title, code, run ID, assigned trainer and class start/end dates from the scanned class. Each response is linked to its class. The class's trainer and staff (admin, training provider, franchise admin, developer) open every response from **View All Reviews** on the Course Feedback card (`adminhtml/feedbackresponses/class/run/<run_id>`): per-question averages plus each learner's ratings and comment (trainers see "Learner 1, 2, …"). At 6:30pm site time on a class's last day (10:30pm for a class still running at 6:30pm, such as an evening class) one **Class Evaluation email** with every learner's ratings and comments goes to the class's trainer, cc the site's staff — SG: Alfred + Tan SC; MY: Alfred + Saeid; GH: Alfred + Siraj — and the same run publishes the class's feedback as reviews on the course page. The form asks for the learner's registered email, so **Feedback Done** on the class Certificate page ticks itself when a learner submits (web or app; older web responses are matched by name), and the trainer can tick anyone else by hand. |
| ⭐ **Featured testimonials** | The hourly **Testimonials** workflow (Agentic Workflows → Marketing) adds good reviews by itself: 5 stars on every rating, a comment of more than 10 words and at least 100 characters, and an AI check that it is real praise with no complaint. Admins can also hand-pick reviews with 5 stars and more than 10 words (anything less is refused) from the All Reviews grid (Featured column, filter, and bulk "Mark as Featured"), then manage the curated set on **Course Reviews → Featured Reviews** — a dedicated page showing exactly what the public sees, with live/hidden KPIs and one-click removal. The homepage shows 4 **random** featured reviews in a band directly under the blog strip, and `/testimonials` lists them all — each card showing the star rating, the quote and a link to the course the learner took. |
| 🔥 **"Most Popular" flag** | A per-course yes/no `course_popular` attribute marks the best-selling courses: a three-flame **Most Popular** ribbon on the course cover (product page and category / search listing cards) plus a matching pill beside the Course Code. Currently set on three SG WSQ courses (Claude Code, n8n, GenAI videos). |
| 🔗 **Social share & likes** | Every course page carries a share bar (LinkedIn, X, Facebook, WhatsApp, Email, copy-link) and a thumbs-up Like button beside the pill-styled review summary — the same share row as the blog. The number on the button is the course page's **view count** (from Magento's `report_event` log, with an "N view(s)" tooltip); clicking still records a one-per-visitor like. |
| 💬 **WhatsApp chat avatar** | Floating support avatar (bobs + blinks) with a WhatsApp badge and a once-per-session greeting bubble; clicking opens suggested questions that launch WhatsApp pre-filled (plus the course name + code on course pages). Per-site avatar and funding question — SG (SkillsFuture/WSQ), MY in a tudung (HRD Corp), GH in kente — `MMD_Whatsapp` + `skin/.../images/chat-avatar-{sg,my,gh}.svg`. Shown only on the homepage, course pages and category pages (never cart, checkout or account) via the `mmd_whatsapp_float` layout handle in `local.xml`. |
| 👥 **Seven-role admin** | Learner / Trainer / Developer / Marketing / Admin / Training Provider / Franchise Admin with session-based role switching and **per-role page enforcement** — each role reaches only its own pages (learners are allow-listed; trainer/marketing/developer are confined by a controller map; admin & Training Provider see everything). |
| 📊 **Training Provider dashboard** | Every card is interactive, in this order: **Learners signed up** (course type, week / month, period), **Sales by Month** (6 / 12 / 24 months), **Popular Courses** and **Popular AI Courses** (period dropdown + Top-N slider; AI courses are matched by course name so the card works on every site), **Last N course sign-ups** (full width; course-type filter + slider 5–50), then **Popular search terms** and **Last N search terms** side by side as tables (period + Top-N slider; results filter + slider 5–50). Search-term periods (last 3 / 6 / 12 months) are summed from a per-day hit log, `mmd_search_term_daily` (migration 1931), written by `MMD_SearchFallback` on every storefront search; "All time" uses Magento's cumulative popularity. The log starts on the day it shipped, so the card shows "counted since <date>" until it covers the selected period. |
| 🎒 **LMS login** | Dedicated `/lmslogin` page on every site for the LMS roles (learner, trainer, developer, marketing) — email + password or **email OTP**; multi-role users pick a role, single-role users land straight on their dashboard. `/learnerlogin` remains as a legacy alias; admin & Training Provider sign in at the staff portal (`/adminlogin`), which accepts every role and uses the same two-column shape — a "Welcome to the Training Provider and Franchise Management System" panel listing the key functions on the left, the OTP-first sign-in on the right. Two-column layout: the left column is **self-registration** (Name, Email, admin-issued Course Run ID, Role: Learner/Trainer, Learner by default) — a learner is enrolled on that class's roster and emailed a welcome asking them to log in (OTP) and download the latest course material; a trainer account is created inactive, pending admin approval, and the admin is notified. On desktop the page fits the window height (no scrolling); on mobile it stacks to a compact header, sign-in, then registration. "Powered by Tertiary Infotech Academy Pte Ltd" sits at the bottom of the sign-in column. |
| 🔁 **SG → partner sync** | One-way export of non-WSQ (C-prefix) courses to MY/GH — bulk "Sync All" or per-course "Sync One" from the partner admin, or triggered remotely from SG's Franchise Management (Course / Category / Schedule Sync via each partner's `api_sync_trigger`). Partner-owned course fees, schedules and trainer info are never overwritten on a course update; Schedule Sync explicitly replaces partner Course Date/Time options with SG's. |
| 🧲 **Recommended Courses rail** | Every SG course page shows at least 5 "Recommended Courses" (Upsell links); shortfalls are topped up with related WSQ courses by category affinity via `scripts/maintenance/backfill-course-upsells.php` (idempotent, no-op on partner sites). |
| 🌏 **Franchise Control Center** | **Franchise Admin** role (SG control site only; assigned to the franchise owner) with its own sidebar: **Control Center** (learners signed up, classes, certificates and fees for every franchise — filter by site, week / month, period; per-franchise 8-week activity table; class ledger with run ID, pax, attendance, certificates, fee and payment status), **Completed Classes** (weekly pull from MY/GH), **Fees & Payments** (per-class fee ledger — SG and MY exempt, every other franchisee charged per billable learner per delivered class, e.g. Ghana USD 20; mark paid per class), **Course / Category / Schedule Sync** and **Partner Settings** (partner URLs + keys, fee per learner per franchisee, certificate release mode per franchisee — auto-send 18:30 or **after the class fee is paid**, pushed to the partner over `api_franchise_control`; paying a Ghana class releases its certificates to every learner). Data is collected daily at 02:30 UTC from SG (local) and each partner's `api_franchise_stats` into `mmd_franchise_classes` / `mmd_franchise_orders` / `mmd_franchise_class_fee`; scope is non-WSQ (C-prefix) courses only. The **Training Provider** dashboard (franchisee admin of ONE site) aggregates all course types for that site with an interactive learners chart (week / month, course type, period), Top-N sliders for popular courses, popular AI courses and search terms, and filterable last-N sign-ups / search terms. |
| 🛡️ **Deploy safety guards** | `apply.php` gives every migration an explicit `@mms_instance` identity, enforces the one-store-per-site topology invariant (a corrupting migration fails the deploy), drains the result of any row-returning statement so a guard's `'SELECT 1'` no-op can't abort the chain on partner sites, and a daily 2AM maintenance cron publishes `/media/health.json`. |
| 🧾 **Streamlined registration checkout** | **Step 1 (Start Registration) explains what comes next, by cart:** on SG a self-sponsored WSQ cart reads that the learner fills up their personal information for the grant and pays nothing upfront (we apply the funding and invoice the net fee); a company-sponsored WSQ cart, that the company fills up its staff and company information and is invoiced the net fee; a non-WSQ cart (and every MY / GH cart) asks for the personal information, or the contact person and learner information when step 2 shows learner rows, and a payment method (`persistent/checkout/onepage/login.phtml`). The cart page's "No upfront payment required" notice shows only on SG and only when the cart holds a WSQ (TGS-) course (`checkout/cart.phtml`). The checkout billing step asks only what a course registration needs, in this order: one name box, Telephone / Email, the learners, Company (optional), Address, City / Country / Zip. On SG, a funded self-sponsored registration also asks for NRIC/FIN, date of birth, nationality and education (a cart that also holds a non-WSQ course keeps the standard fields and every payment option); funded course pages no longer show the trainee names / additional message box (the SWDA form collects those details). **One name box and learner rows, every cart, every site:** First Name / Last Name are replaced by one box, labelled **Learner Name as per NRIC** (SG funded, self-sponsored), **Contact Person Name** (any company-sponsored course, WSQ/IBF or non-WSQ, or more than one learner registered) or **Learner Name**. On a non-WSQ course, a person registering only themself gives just that name, which goes on the certificate; with more than one participant (or a company contact), the step has one row per participant: **Learner Name** and **Learner Email** (learner 1 defaults to the contact person; learners of one course need different emails), each put on the class roster with their own email and certificate name, and listed on the order page, registration email and invoice. Funded (WSQ/IBF) courses never ask for learner rows: the SWDA form collects the learner's details and the LMS issues the certificate in the NRIC name. Course pages no longer show "Name(s) on Certificate" (nor, on non-WSQ courses, the message boxes). Fax is removed and State/Province is hidden (no SG/MY/GH country requires one); on SG, City defaults to "Singapore". **On SG the step changes by cart** to collect what TPG enrolment and the grant application need: a self-sponsored funded (TGS-) registration becomes **Learner Details for SWDA/IBF Funding Application** (no Company; required NRIC/FIN, date of birth, nationality defaulting to Singaporean, highest education level); a company-sponsored one becomes **Company Contact Person Info and Company Details** (required Company Name and UEN, "Company Address"); a non-WSQ (C-) cart keeps the standard fields as **Learner Details**, and its payment step reads **Payment Information**. NRIC/FIN check letters, nationality, UEN and age are checked in the browser and again on the server, with the same rules as the LMS's SWDA forms. Responsive grid: two or three columns on desktop, City full-width over Country + Zip on tablets, one column with 16px / 44px touch-friendly fields and a full-width Continue button on phones. Ultimo override `persistent/checkout/onepage/billing.phtml` + the "Checkout: billing step layout" block in `custom.css`, shared by every site. On the cart page the Discount Code box sits flush left (no shipping-estimate column, since courses never ship), and on SG carries the small print "Funded courses are not eligible for discount." |
| 🎟️ **Payments** | Stripe, HitPay, PayNow and bank transfer. The static PayNow QR (`media/wysiwyg/paynow-tertiary-blue.png`; the old purple `paynow-tertiary.jpg` stays for already-sent emails) is shown on the `payment-methods.html` CMS page, under the SG checkout's PayNow option (`rs_payment/form.phtml`, `cash` method, store `singapore`) and is the fallback in the registration email. The instructions under each checkout payment option and the Bank Transfer account details (holder Tertiary Infotech Academy Pte. Ltd.) are payment settings in the database (`payment/<code>/customtext`, `payment/bankpayment/bank_accounts`), not template text. |
| 🧾 **QuickBooks invoices** | Non-WSQ (C-prefix) registrations get a QuickBooks Online tax invoice from the order page (Create QuickBooks Invoice / QuickBooks Invoice PDF; `MMD_QuickBooks`, Company Setting → Integrations → QuickBooks). Each site uses its **own** Intuit app and sign-in; never the LMS's Intuit apps or its refresh token, so the LMS's QuickBooks keeps working. Funded (TGS-) courses are invoiced by the LMS. |
| ✉️ **Course registration email** | The New Order email of each site is an editable template in the clean class-email style, no banner (migration 2019): Dear buyer, a **Your registration** card (courses, options, fees, buyer, payment method), then per site. **SG** has four formats picked from the funded (TGS-) course and its Sponsorship option: **SWDA Personal**, **SWDA Company**, **IBF Personal**, **IBF Company**. Each shows the QR code and a button for its form on the LMS (a signed `/order-form/<order item>` link, twin of ai-lms-tms `storefrontLinkRule.ts`), the numbered steps (SkillsFuture Credit switch, pro forma invoice, Claim ID for Personal; staff details and supporting documents for Company; invoice sent automatically), then, when the course carries the badge, the **Enhanced SFEC** steps for a company ($10,000 wallet: unlock on OurWorkforce, submit the claim) and the **PSEA** (withdrawal form, reply with it attached) and **UTAP** steps for a learner, and PayNow (QR with the order number as reference) and bank transfer steps; non-funded orders get the payment steps with the order total. A funded course's fee shows the original fee, the fee after the 50% or 70% subsidy, GST (9% of the original fee) and the final amount; the email ends with **Reschedule your class** and **Withdrawal** buttons (migration 2020) to `class-reschedule.html` and the Withdrawal Form (`class-withdrawal.html`), and a line to the Refund Request form (`refund-request.html`, a refund while staying in the class; migration 2035). The forms are saved (`mmd_reschedule_lead`, `mmd_refund_lead`, admin grids) and emailed To the Finance team, Cc the Operations team (`mmd_email/staff_teams/finance|operations`, as the LMS's Company Setting → Teams). **MY**: booking received, what happens next, HRD Corp. **GH**: details, calendar invite, Ecobank QR payment. Code: `MMD_Email_Helper_Registration` through `MMD_Proforma_Model_Order` getters. |
| 📜 **Certificates & attendance** | Per-session (AM/PM) e-attendance per class day. The trainer's **Take Attendance** button (top right of the session tabs) shows one QR for the whole class under the course title and course code, with the **Course Run ID** (e.g. C004165) below the QR, titled with the session a scan checks in for right now, e.g. **Session: Day 1 AM (8am to 12pm)** (AM 8am to 12pm, PM 12pm to 6pm on a class day; closed otherwise; the title updates every minute). The magnifier in the corner of the QR window zooms the QR to full screen for a projector. The QR opens a public, signed check-in form (`/checkin/…`, no login) headed by the course title, course code and a large Course Run ID, with a **Learner / Trainer** toggle (Learner by default): Name, Email, Phone (optional), a finger signature and Check In, with the session, date and time filled in. **Trainer** signs the session as the class's trainer (only the trainer assigned to the class; never added to the roster). A mistyped email (no mail server for the domain) is shown to the learner to correct instead of a generic error; an email already known (this class or a learner account) fills in the name. Learners enter only name, email and an optional mobile: a learner not yet in the class is registered (learner account + roster) on their first check-in, and registered for the course's practice exam if it has one. The learning-portal link on the success page carries the class code, so the Course Run ID is never typed. From the next session a learner's phone number alone finds them on that class's roster (the email is shown masked), and the phone also remembers the details (browser storage plus a 30-day check-in cookie), so the next session's form is already filled in. The **signed attendance sheet (PDF)** carries the company letterhead (logo, company name and UEN from Company Settings; SG = Tertiary Infotech Academy Pte. Ltd., UEN 201200696W) and the course info in check-in order: Course Title, Course Code, Course Run ID. Trainers can download the saved attendance of their own classes as **.xlsx**: the selected session, or all sessions (a summary sheet with each learner's sessions present and attendance %, plus one sheet per session), on the website or in the TC LMS app (`/mobileapi/trainer/export`). Plus certificate-of-achievement generation for non-WSQ (C-prefix) classes only (WSQ and other funded courses get theirs from ai-lms-tms) — auto-sent at 6:30pm, one email per learner with their own PDF and a congratulations note, to learners whose attendance is at least the threshold (60% on SG, MY and GH; admins can change it on the class Certificate page). The email goes from the site's own mailbox with a per-site Reply-To (SG sales@tertiarycourses.com.sg, MY sales@tertiarycourses.com.my, GH siraj@tertiarycourses.com.gh) and Bcc (MY saeid@tertiarycourses.com.my, GH siraj@tertiarycourses.com.gh). Admins get an **E-Attendance** card on the course page: every class of the course, newest first, with present / roster per session, a learner x session grid and the same downloads (.xlsx, signed sheet PDF and, on Malaysia, the HRD Corp T3/01 sheet); picking a class there points the page's Certificate and Quiz Results cards at it. On the class page the trainer's **Certificate of Achievement** card is a link that opens the class Certificate page directly, which lists every learner (contact, attendance, feedback done) with Send to All / Send Selected for manual sends on every site (a learner who already has a certificate is sent it again). On Malaysia, the check-in form also collects each trainee's employer, citizenship, NRIC (MyKad) / passport no. and sex, and E-Attendance downloads the **HRD Corp attendance list PSMB/SBL-KHAS/T3/01 (PDF)**: a copy of HRD Corp's own form (US Letter, same layout, Arial Narrow / Times-width fonts bundled in `lib/LiberationFont/`), one per class day and per employer, with each present trainee's check-in signature. On Malaysia, certificates of attendance need 60% of training hours, and a daily 9am reminder emails the trainer and sales@ a direct E-Attendance link when a finished class's final attendance is not confirmed. |
| 📣 **Autonomous newsletter** | Agentic-flyer pipeline on each site (SG, MY, GH; reviewers, MailerLite group, sender and optional `mmd_marketing/api/reply_to` are per-site config in that site's own DB): designs a course flyer Mon & Thu 10am → manager approval (either manager, via email **or** admin) → MailerLite blast Mon & Thu 8am with a static R2-hosted registration QR. Hard cap **2 flyers/week** for the autonomous flow; nothing sends without approval. The admin queue carries a per-row **design brief** — free-text special instructions (steers the AI copy **and** the colour scheme: named schemes or any hex repaint the whole design) plus a pinned intake date validated against the course's real published Course Dates; the brief dialog opens automatically the moment a course is added to the queue, so instructions are set before the design run can pick it up. A brief is never silently dropped: if the AI copy step fails, the run aborts instead of shipping the previous design's copy, and the queue row (the only copy of the brief) is restored to the head of the queue for a retry. A colour ask is persisted independently of the copy step, so it repaints even if the wording regeneration fails. |
| 📧 **Newsletter subscriber sync** | Daily 4am cron adds new order emails to the site's own MailerLite subscriber group, plus a one-shot historical backfill. Learners who previously unsubscribed are never re-added. API key, group, source store and on/off are all Company Settings, so every franchise site points at its **own** list. |
| ✍️ **Agentic lead-magnet blog** | `/blog` with slug URLs, SEO meta + BlogPosting / FAQPage / BreadcrumbList JSON-LD (FAQ schema auto-extracted from each post's native `<details>` accordions), Magento-tag reuse, likes, social share, R2 hero images. An agent team writes 2 posts/week: a research agent (Claude web search) scouts the latest AI topics, a writer agent produces an in-depth post with a branded, topic-themed auto-generated hero (13 keyword-picked themes incl. a Microsoft Copilot family, so a series of posts renders as one set), managers approve via email or the admin timeline, and approved posts publish Tue & Fri 9am, then auto-share to LinkedIn + Facebook. Admins queue the next courses from the Blog pipeline panel. |
| 🔌 **Course catalog APIs** | Key-authenticated read-only JSON feeds of the SG catalog — `/courses/api_wsq` (TGS- courses) and `/courses/api_nonwsq` (C- courses), kept as separate endpoints so the two funding tracks never mix. Add `?fields=full` for the long description, suitability, prerequisites and assessment. Per-course and schedule lookups live at `/courses/api_courses?sku=` and `/courses/api_schedule`. Every endpoint is documented in the admin **API Summary** panel. |
| 🔍 **AI-Overview-ready schema** | Course pages emit rich Course JSON-LD — SKU as `courseCode`, aggregate review rating, and **real upcoming class dates** as `CourseInstance` entries parsed from the Course Date options — plus BreadcrumbList; the blog emits BlogPosting / FAQPage / CollectionPage. Structured data only, zero visual change. |
| 🏷️ **Render-time SEO titles** | `MMD_Seotitle` composes every `<title>` at render time: the per-site brand suffix (`\| Tertiary Courses Singapore/Malaysia/Ghana`) and, on SG funded courses, a leading `Funded up to 70% IBF` > `Funded up to 70% CASL` > `Funded up to 70% WSQ` prefix (MY courses: `HRD Corp Funded`). The stored `meta_title` of SG funded, MY and GH courses holds that full rendered title (so Edit Course shows the funding and brand; the admin AI SEO generator writes it in that form), while SG non-WSQ courses and categories stay bare; the composer is idempotent, so nothing double-prints. Meta descriptions (130–160 chars) follow per-site rules: SG funded courses end with a badge-derived funding line ("Up to 70% WSQ funding; SkillsFuture Credit and UTAP claimable."), SG non-WSQ courses carry no funding words, MY pages say "HRD Corp claimable", GH pages carry no funding language. Full standard: `.claude/rules/seo-meta.md`. Structured data: `EducationalOrganization` on the homepage, `Course` + `BreadcrumbList` on course pages, `CollectionPage` + `BreadcrumbList` on category pages; every site's homepage has a single `<h1>` (CMS `content_heading`). |
| 🎯 **Keyword landing pages** | One category page owns each priority search keyword on every site (same URL on SG / MY / GH), targeted with and without the country name: AI, generative AI, agentic AI and AI agents training, Claude / Claude Code training, Claude certification, ChatGPT & Codex, Microsoft Copilot, AI security, Gemini, IoT, quantum computing, DevOps, Microsoft certification, Autodesk, Revit and AutoCAD training. Each page has a keyword-led title and meta description, a keyword H2, the keyword bolded ("Claude training in Singapore" and bare "Claude training") at 1–3% density, the site's real course list, FAQs, the per-site funding line and cross-links. Every course overview and category description also bolds 1–3 of its own keywords (course overviews only in the intro paragraphs, which the course template doesn't pattern-match). Every AI course also links back to the hub with "This course is part of our AI training in <country> ... See more <series keyword>", putting "AI training" / "AI courses" on each course page and giving the hub keyword-anchored internal links. SG ships as migrations `1877`–`1880`; MY / GH are applied to each partner's own DB. URL hygiene in `.htaccess`: every layered-nav filter (incl. `software`) gets `X-Robots-Tag: noindex, follow`, malformed `/https://www.tertiarycourses.com.*/<page>` links 301 to `/<page>` on the same host, and crawler-trap query strings with a chained `amp;amp;` (re-escaped `&`) get `410 Gone` before Magento boots. |
| 🗺️ **Per-site sitemaps** | Each site generates its own `/sitemap.xml` from its own DB, with blog posts added by `MMD_Blog`. A site can leave out course listings with no visible courses by setting `sitemap/category/exclude_empty = 1`; the pages stay live and return to the sitemap once they have courses. On for MY and GH, off for SG. |
| ⚡ **Mobile page speed (LCP)** | Search Console's mobile Core Web Vitals fail only on LCP, so the storefront prioritises the main image: the course cover (`#image-main`) and the category banner carry `fetchpriority="high"` (category banner via the Ultimo override `template/catalog/category/view.phtml`), `<head>` preconnects to the R2 image host (from `R2_PUBLIC_URL`) and the Google font hosts, and the product-review Cloudflare Turnstile (~800 KB) loads on first interaction with the review form instead of on every course page view. Storefront redirects build `https://` targets from the proxy's `X-Forwarded-Proto`, so they never take an extra http hop. |
| 🎨 **Ultimo storefront** | Premium responsive theme + a custom dark admin theme. The `design/package/name = ultimo` setting is pinned by migration (1847) so a stray config save can't drop the storefront to stock Magento. The favicon follows the `design/head/shortcut_icon` setting on both the storefront and the admin/login pages; SG uses the Tertiary Infotech Academy icon (`media/favicon/default/favicon_tia.*`, migration 1850), while partners keep their own. The homepage's left **Course Categories** sidebar shows only the **AI Courses** branch and opens it, plus its **AI Applications Series** submenu, by default on every site (`template/infortis/ultramegamenu/categories.phtml`, matched by category name). |

## Tech Stack

Scheduled, unsent newsletter flyers can be reopened with **Request changes & review again**.
The pipeline verifies MailerLite cancellation before regenerating from feedback,
releases the cancelled send slot, and requires fresh manager approval. Already
sending or blasted flyers cannot be reopened; existing social posts are unchanged.
Run the isolated regression checks with
`docker exec ai-mms-web-1 php /var/www/html/scripts/local-dev/test-flyer-scheduled-changes.php`.
**Credentials → AI Provider** selects Claude (existing OAuth/API configuration) or
OpenAI OAuth globally for email reply drafts, blog research/writing, newsletter
chat, flyer revisions, SEO and brochure copy. OpenAI uses **`gpt-5.6-sol`** via the
official **`@openai/codex-sdk` (0.149.0)**. Optional, explicitly enabled fallback uses
**`@anthropic-ai/claude-agent-sdk` (0.3.268)** and a tested
Claude OAuth connection with **`claude-opus-5`**. OpenAI is tried first; failed
generation retries once through Claude with the same prompt/images/research mode.
Fallback use is logged in `var/log/ai-provider.log`; both failures hold the content.
The **Claude OAuth — Opus 5 backup** card tests and encrypts replacement tokens
without changing the primary provider. It also supplies the managed Claude
connection when Claude is selected as primary. Import a Codex
ChatGPT OAuth `auth.json`; **Test & save provider** validates model access before
activation. Only admin/training-provider roles can change the global connection.
OAuth tokens are encrypted in the database, never displayed, and materialised
only in private temporary sessions (no shell, plugins or app tools). Reference
images and blog research web search are preserved. Keep auth.json out of Git,
email and chat. Changing providers does not approve or send pending content.
See [OpenAI authentication](https://learn.chatgpt.com/docs/auth) for device login.

Both OAuth-compatible SDKs run through `scripts/ai/bridge.mjs` with pinned,
lockfile-verified dependencies and Node 22 in Docker. The Codex SDK uses the
checksum-pinned Codex runtime; Claude Agent SDK uses its matching bundled runtime.
These are the official agent SDKs, not REST API-key clients. SDK environments
are isolated, tool access is disabled except explicitly requested research search,
and credentials/prompts are not included in error output. Run SDK boundary tests
with `node --test scripts/ai/bridge.test.mjs` after `npm ci --prefix scripts/ai`.

Claude-mode flyer generation routes subscription OAuth through the installed
Claude client; API keys use the Messages API. Organisation-level access denials hold the revision
without emailing rejected copy and display an actionable admin error. Authentication
routing checks: `docker exec ai-mms-web-1 php /var/www/html/scripts/local-dev/test-flyer-claude-auth.php`.
Provider checks: `docker exec ai-mms-web-1 php /var/www/html/scripts/local-dev/test-ai-provider.php`.

| Layer | Technology |
|-------|------------|
| **Platform** | OpenMage LTS v20.12.0 (Magento 1.x) |
| **Language** | PHP 8.2 |
| **Database** | MySQL 5.7 |
| **Web Server** | Apache 2.4 |
| **Frontend Theme** | Infortis Ultimo (responsive) |
| **Caching** | Redis (config / full-page / block) |
| **Payments** | Stripe, HitPay, PayNow, Bank Transfer |
| **Email** | Aschroder SMTP Pro |
| **Containerisation** | Docker Compose |
| **Deployment** | Coolify (auto-deploy on push to `main`) + Cloudflare R2 (media) |

## Architecture

```
        FRANCHISE PARTNERS — same codebase, each on its own server + DB
           🇸🇬 com.sg          🇲🇾 com.my          🇬🇭 com.gh
        (one store per site · independent · no cross-site redirects)
                                       │
                                       ▼
┌──────────────────────────────────────────────────────────────────────────┐
│  STOREFRONT  (Ultimo theme · course-registration portal)                   │
│  Browse courses → register (cart/checkout) → pay → confirmation email       │
└──────────────────────────────────────────────────────────────────────────┘
                                       │  order = registration
                                       ▼
┌──────────────────────────────────────────────────────────────────────────┐
│  BACKEND  (cron, every 1 min — out-of-band, frontend untouched)            │
│  ClassFormation → CourseRunEnrolmentService                                 │
│        │                                   │                                │
│        ▼                                   ▼                                │
│  course_runs  (class instance,        course_run_enrolments (roster,        │
│   class_id = C000042 …)                idempotent INSERT IGNORE)            │
└──────────────────────────────────────────────────────────────────────────┘
                                       │
                                       ▼
┌──────────────────────────────────────────────────────────────────────────┐
│  ADMIN  (Training Management System · dark theme · seven-role ACL)          │
│  Classes · Rosters · Trainers · Attendance · Certificates · Pro Formas      │
└──────────────────────────────────────────────────────────────────────────┘
```

**Franchise data model — six axioms:** Product = Course · Class identity = `(course_code, title, start_date)` · Class storage = one `course_runs` row (`class_id` like `C000042` — uniform per-site sequence) · Order = Registration · Roster = `course_run_enrolments` · Users = six-role union with unified accounts.

## Project Structure

```
ai-mms/
├── app/
│   ├── code/
│   │   ├── core/Mage/      # OpenMage LTS core
│   │   ├── local/MMD/      # Custom franchise modules (see below)
│   │   └── community/      # Stripe, HitPay
│   ├── design/             # Storefront + admin templates (.phtml)
│   └── etc/                # local.xml, modules/
├── skin/                   # Ultimo theme + dark admin theme (CSS/JS)
├── lib/                    # Varien / Zend / Magento libraries; LiberationFont/ = PDF fonts
├── migrations/             # Numbered *.sql applied by apply.php on deploy
├── scripts/                # local-dev fixups, maintenance, provision, security (report builder + weekly scan)
├── seed/                   # Scrubbed base DB for new partner instances (no secrets)
├── docker/                 # entrypoint.sh, php.ini, Apache config
├── docker-compose.yml      # Local dev stack (web + MySQL)
└── Dockerfile              # Production image
```

### Custom Modules (`app/code/local/MMD/`)

| Module | Purpose |
|--------|---------|
| **RoleManager** | Seven-role admin system + class/roster management + class-id generation + role-aware class calendars (trainer/learner **My Calendar**, admin **Training Calendar**) + learner **Browse Courses** (`Model/BrowseCourses.php`) + Google Calendar class-event sync (`Model/Cron/GoogleCalendarSync.php`). |
| **Proforma** | On-demand Pro Forma Invoice PDF (self-sponsored SFC claims; WSQ funding breakdown). |
| **Appeal** | Internal Candidate Appeal Form (`/appeal/`), admin grid `adminhtml/appeallead`; emailed to Finance + Operations and saved in the LMS. |
| **Psea** | `/psea-submission/` (PSEA withdrawal form) and `/sfc-submission/` (SFC claim evidence): emailed to Finance, copy in sales@'s Drive. |
| **CourseImage** | AI cover-image renderer + funding-badge tags (the same tags drive the storefront chips, the cover, the WSQ Funding card, and the Free AI Subscription perk card), plus the "Most Popular" course flag (`isPopularCourse`). Covers are pre-rendered PNGs on R2 with the badge chips baked in, so after a badge change re-render the affected courses with `scripts/maintenance/rerender-covers-for-badge.php --apply --badge=<name> [--sku=<SKU,SKU>]`. |
| **EmailLogin** | Email-only admin login. |
| **FlatCategoryUrl** | Flat category URLs (`/<url_key>.html`) across all stores. |
| **CustomOptions** | Enhanced product options with SKU upgrade policies; class-schedule templates (Manage Class Schedule) plus a read-only **Schedule Distribution** report comparing active courses vs schedules per duration series, with rebalancing advice. A template holds its option values (e.g. the Mode of Training label, "Virtual Class by LiVE Instructor" on SG) and each course keeps its own copy, so a rename changes both. |
| **Enhancedsalesgrid** | Admin sales-grid filters & rendering. |
| **BankPayment** | Bank-transfer payment method. |
| **RS_Sfec** | The old "Enhanced SFEC" checkout radio (clone of RS_Citrep; migration 1874, renamed by 2021). Since 2026-12-19 the SG checkout offers Enhanced SFEC as a checkbox (FundedPayment) and hides this radio; the method stays for historical orders. |
| **FundedPayment** | SG checkout payment options by cart. A funded (TGS-) cart, self- or company-sponsored, has two sections: **Funding Options** (WSQ/CASL Funding or IBF-STS Funding, selected from the course type: IBF-STS when every course is IBF, else WSQ/CASL; the learner can change it; stored on the payment as `funding_option` and sent to the LMS as `facts.fundingOption`) and **Payment Options for the Nett Fee after Subsidy**: Invoice for Nett Fee, PSEA (when every course carries the PSEA badge: its note links the MOE PSEA Withdrawal Form and the `/psea-submission/` page, which emails the filled form To the Finance team and saves a copy in the PSEA folder of sales@'s Google Drive), Bank Transfer, PayNow, HitPay for a self-sponsored cart; Invoice for Nett Fee, Enhanced SFEC, e-Invoice, Bank Transfer, PayNow, HitPay for a company-sponsored one. **Invoice for Nett Fee** is the Company Invoicing method retitled for these carts, with the note "Invoice for the nett fee will be sent after the registration."; it is listed first and selected by default (`MMD_FundedPayment_Model_Invoicing`, `funding-options.phtml`). Mixed carts keep one list with an **Enhanced SFEC** checkbox that goes with any payment option (stored on the payment as `enhanced_sfec`, shown as an "Enhanced SFEC: Yes / No" row in the registration email, and sent to the LMS as `facts.enhancedSfec` on the order receipt for its invoice); non-WSQ (C-) only = e-Invoice, Company Invoicing, Bank Transfer, PayNow, HitPay, except an all-self-sponsored non-WSQ cart = Bank Transfer, PayNow, HitPay. A cart or order of non-WSQ courses only shows no funding information: no Company Invoicing note (`MMD_FundedPayment_Model_Invoicing`) and no "Funded courses are not eligible for discount." line on the cart. A mixed or other cart (self- and company-sponsored courses, funded and non-WSQ courses together, or no sponsorship chosen) gets every option and the checkbox. Where the company options show, the WSQ/CASL and IBF-STS options carry a note that the company contact is invoiced for the nett fee after SWDA / IBF-STS funding or Enhanced SFEC. The Company Invoicing note tells a company that wants SWDA or IBF funding to choose the WSQ/CASL or IBF option instead (migrations 2022, 2023). Step 2 of the SG checkout also changes by cart (`Helper/Registration.php`): the learner's NRIC/FIN, date of birth, nationality and education for a self-sponsored funded course, the company name and UEN for a company-sponsored one, stored on the quote and order (`mmd_learner_*`, `mmd_company_uen`, migration 2024). Every cart on every site: one name box (`contactKind()`: Learner Name as per NRIC, Learner Name or Contact Person Name). Non-WSQ courses with more than one participant or a company contact: a learner name and email per participant, kept on the cart item (`mmd_learners`) and copied to the order item, from which class formation enrols each learner. |
| **Branchscope** | Legacy per-country store-view switcher — superseded by the one-store-per-site franchise model; retained for backward compatibility. |
| **Certificate / Attendance** | Certificates of achievement + e-attendance (QR check-in, Take Attendance QR) + the class WhatsApp Group (`Helper/Whatsapp.php`, `adminhtml/whatsapp/save`). |
| **Affiliate** | Affiliate Marketing: `/affiliate-<code>` tracking router + 90-day cookie, cart-to-affiliate observer (no checkout/order events), 15-min referral cron, attended-only commission, payouts, and the affiliate sign-in page `/affiliate/account` (emailed code). |
| **PracticeExam** | Per-course practice exam link (`mmd_course_practice_exam`, migration 1933), the class-page Practice Exam section, and the signed public self-register page (`/practiceexam/register/…`). Off until the exams API token is set in `core_config_data` (SG only). |
| **LessonQuiz** | The course Lesson (topics, sub topics, links, embedded videos, quizzes): Lesson builder in the course editor, the Lesson card on the class page, quiz storage (`mmd_lesson_quiz`, `mmd_lesson_quiz_attempt`, migration 1949), the signed public quiz page (`/lessonquiz/index/index/…`) and the quiz endpoints of the learner API (`/mobileapi/learner/quiz`). |
| **MobileApi** | JSON API (`/mobileapi/*`) for the native learner apps TC LMS SG / MY / GH, plus the site's own **App Store / Google Play badges** (`Helper/Data.php::appBadgesHtml`) on the staff and learner login pages, the admin top bar and the storefront footer. The admin top bar (learner, trainer, developer and the admin roles) uses the ai-lms-tms outlined pill (logo + store name, theme colours in light and dark); the login pages and the storefront footer keep the stores' black badge. A store is listed only once the app is live there (GH: Google Play only). See `docs/mobile-learner-api.md`. |
| **AccountSync** | Unified learner ↔ shadow admin accounts. |
| **EmailTemplates** | System → Transactional Emails: every template has a **CC** list (`core_email_template.cc_emails`, added to every send of that template) and a **Send Test Email** button that renders it with sample data and sends it to the admin only. Ships the two editable non-WSQ class templates (Final Class Confirmation 7 days before, Welcome to LMS 3 days before) that RoleManager's daily 10:00 job sends on SG, MY and GH, one email per CONFIRMED C-class from the site's sales@ address to support@ with learners in Bcc; the class's trainer gets each one in an email of their own. See `docs/class-learner-emails.md`. |
| **Reschedule** | Class reschedule workflow. The learner form (`/class-reschedule.html`: email code, their classes that have not started, the dates each can move to) saves every request in `mmd_reschedule_lead` (learner, course, original and new start date, status), then moves the learner at once: a non-WSQ (C-) class in this system, a WSQ (TGS-) class through the LMS (`POST /api/external/reschedule-request`, hourly retry). A new class with no trainer starts Trainer Assignment; an old class with no learner left is cancelled, its Google Calendar events removed (Google emails nobody) and its trainer emailed that it is cancelled. On success the learner gets a confirmation email, Cc the Finance and Operations teams; anything not moved is emailed to staff. Admin grid: Class Management → Reschedule Requests. Flow chart: Agentic Workflows → Training → Reschedule. |
| **Refund** | Class withdrawal and refunds, the twin of Reschedule. The **Withdrawal Form** (`/class-withdrawal.html`: email code, the learner's classes that have not started, refund details) saves every request in `mmd_refund_lead`, then takes the learner off the class at once: a non-WSQ (C-) class in this system, a WSQ (TGS-) class through the LMS's Withdrawal Subflow (`POST /api/external/withdrawal-request`, hourly retry), which also cancels the learner's TPGateway enrolment; a class with no learner left is cancelled, its Google Calendar events removed and its trainer emailed that it is cancelled (Cc the Operations team). The **Refund Request** form (`/refund-request.html`) is for a refund while the learner stays in the class and changes no class. The learner gets one email: from the LMS for a WSQ class, with the number of everything that was cancelled, or this site's own confirmation. Every request emails the Finance team, Cc the Operations team, with the refund amount and class details; no money moves here. Admin grid: Class Management → Withdrawal & Refund Requests. Flow chart: Agentic Workflows → Training → Withdrawal. |
| **MagentoCaptcha** | Cloudflare Turnstile spam protection shared by the storefront lead/reschedule forms. |
| **Courses / Leads** | Course CRUD + admin grid; read-only catalog/schedule/search JSON APIs (`api_wsq`, `api_nonwsq`, `api_courses`, `api_schedule`, `api_search`, `api_faq`, `api_contact`) sharing one auth + envelope via `Helper/Catalogfeed.php`; contact-form lead capture with auto-reply, AI-drafted replies for every lead type — General Enquiry, Corporate Training, Franchise Enquiry and Customised Training (Claude drafts each reply with a type-specific brief, reviewers approve via a confirm-before-send link, approval auto-sends; all replies sign off with a unified support signature with clickable email/WhatsApp contacts, using the site's own brand, mailbox and phone on partner sites) and MailerLite auto-subscribe on capture (opt-outs never re-added), plus a "Send to MailerLite" mass-action and per-lead sync checkbox in the Leads grid. |
| **Courses: funded order hand-off** | `Model/LmsOrderPush.php` (Singapore only, off unless `mmd/lms_order_trigger/enabled = 1`): the moment a funded (`TGS-`) order is placed or cancelled, one POST to the LMS (ai-lms-tms) `/api/external/mms-order` carries a full registration-feed receipt per item (learner, course, dates, run ID, sponsorship, payment, company with its UEN, and a self-sponsored learner's TPG details from checkout: NRIC/FIN, date of birth, nationality, education). The call runs after the buyer's page is sent and never fails checkout; an item the LMS has not confirmed 45 s later is emailed as an escalation. Replaces the every-minute `mmd_courses_lms_order_trigger` cron. Only funded (`TGS-`) registrations go to the LMS: the push and the registration feed the LMS reads (`/courses/api_tms_registration_feed`) never carry a non-WSQ (C-) registration. |
| **WorkflowGuides** | Admin **Agentic Workflows** page (formerly SOP / Workflow Guides): an animated chart per workflow, in six categories that fold in the sidebar, each workflow with its own icon, as in ai-lms-tms (WSQ Processes and Finance on Singapore only). Two tabs per workflow: **Workflow** (the chart) and **Execution** (its run history; on Singapore, Web Registration, WSQ Registration and the SWDA Personal and Company Forms list the LMS's own executions, so both systems show the same runs). **Registration**: Web Registration (WSQ course? -> WSQ Registration Subflow on Singapore: sent to the LMS (ai-lms-tms), order Enrolled; otherwise, and every order on MY / GH -> Non-WSQ Registration Subflow: class and learner, one Google Calendar event per class day -> Trainer Assignment -> once the trainer accepts, Confirmed on the Admin Calendar, one Meet link, trainer as guest and Meet co-host -> Pre Class Info). **Training** (non-WSQ classes, in the ai-lms-tms Class Delivery order): Trainer Assignment (event trigger + schedule trigger -> one subflow; reminder 3 days after an unanswered invitation, expiry and the next trainer at 7 days, checked hourly; accepting gives the trainer's account the Trainer role and makes them Meet co-host; "no trainer left" alert on its own To / Cc lists, migration 2015), Assignment Subflow, Ranking Subflow, Pre Class Info (7- and 3-day emails to learners and trainer, the trainer's copy with an attendance + class survey checklist; a class confirmed late gets the missed emails within a minute, and an hourly check 07:30-21:30 makes sure every Confirmed class has sent Welcome to LMS to its learners and trainer, latest 09:00 on class day, migration 2016), Delivery Subflow (attendance, Lesson, quizzes, feedback), Class Evaluation Subflow (the learners' feedback emailed to the trainer in the evening of the class's last day, cc the site's staff, then published as course-page reviews), Reschedule, Withdrawal and Certificate. **WSQ Processes**: SWDA Personal Form and SWDA Company Form. **Finance**: Invoice Request. **Marketing**: Newsletter (AI flyer -> reviewer approval -> booked send day), Blog (AI research and writing -> reviewer approval -> Tue/Fri publish and social share), Lead Capture (enquiry forms -> staff email -> AI-drafted personal reply approved by a reviewer) and Reach Subscriber (registrations and enquiries join the site's newsletter list). **Security**: Data Sanitisation (every Sunday 2 AM, orders, leads and enquiries older than 6 months keep only the last 4 characters of an NRIC and phone number and the year of a date of birth; also the copies in rosters, request forms, every lead form, the old waitlist, address books and idle learner accounts; by hand `scripts/maintenance/data-sanitisation.php`, a dry run without `--apply`). Each page shows the status of the jobs behind it, every email the workflow sends with its To / Cc, the editable alert and escalation recipients, and a "workflow stopped" alert email (migration 2001). |
| **Marketing** | Marketing → Email Marketing: autonomous agentic-flyer newsletter pipeline — cron design (Mon/Thu 10am), signed email + backend manager approval, guarded scheduling in Hostinger Reach (Blastguard: one blast per send day, max 2/week; send days per site in `mmd_marketing/newsletter/send_days`, default Mon/Thu 8am, Ghana Monday only), subscriber-growth + campaign KPIs, hard-bounced addresses unsubscribed daily. Also hosts the daily 4am order-email → MailerLite subscriber sync (`Model/Cron/Subscribersync.php`, backfill `scripts/maintenance/mailerlite-import-order-emails.php`) — per-site config, opt-outs never re-added. |
| **Reviews** | Featured reviews as storefront testimonials — an `is_featured` flag on the stock `review` table (no parallel testimonial table), driven from the All Reviews grid (Featured column + filter + "Mark as Featured" mass action), the review edit form, and a dedicated **Course Reviews → Featured Reviews** admin page (curated list + KPIs + one-click remove). `Model/Testimonials.php` adds good reviews every hour (rules, then AI; one decision per review in `mmd_review_testimonial`); a review staff took off is never added again. Renders 4 random featured reviews on the homepage after the blog strip, and all of them at `/testimonials`. |
| **Blog** | CMS-style lead-magnet blog — Marketing → Blog & SMM admin with the agentic pipeline timeline (research agent → writer + auto hero → approval → Tue/Fri 9am slots → LinkedIn/Facebook share), a recent-posts table (title, linked course codes, stage, schedule, likes, preview/approve actions), a drag-to-reorder next-course queue, and a rich in-admin article preview modal (desktop/mobile viewports, works for unpublished posts); `/blog/<slug>` storefront with likes + share. |

## Getting Started

### Prerequisites

- [Docker Desktop](https://www.docker.com/products/docker-desktop/) installed and running
- A base database dump (`courses_mysql2.sql`) placed in the project root

### Installation (recommended: Docker Compose)

```bash
# 1. Clone
git clone https://github.com/alfredang/ai-mms.git
cd ai-mms

# 2. Configure environment
cp .env.example .env                       # set MySQL passwords + API keys
cp app/etc/local.xml.example app/etc/local.xml   # match DB credentials to .env

# 3. Build and start the stack
docker compose up -d --build

# 4. Import the base database
docker exec -i ai-mms-db_mysql-1 \
  mysql -u root -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE" < courses_mysql2.sql

# 5. Apply migrations (schema + data) via the real runner
docker exec ai-mms-web-1 php /var/www/html/migrations/apply.php

# 6. Apply local-dev fixups (localhost URLs, disable admin captcha, enable products)
for f in scripts/local-dev/*.sql; do
  docker exec -i ai-mms-db_mysql-1 mysql -u root -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE" < "$f"
done

# 7. Install Composer dependencies + clear cache
docker exec ai-mms-web-1 bash -c 'cd /var/www/html && composer install --no-dev --optimize-autoloader'
docker exec ai-mms-web-1 bash -c 'rm -rf /var/www/html/var/cache/* /var/www/html/var/full_page_cache/*'
```

### Access

| Service | URL |
|---------|-----|
| Storefront | http://localhost:8080/ |
| Admin Panel | http://localhost:8080/`<frontName>`/ (the `frontName` is set in `app/etc/local.xml`) |
| MySQL | `localhost:3307` (credentials in `.env`) |

### Docker Services

| Service | Image | Port |
|---------|-------|------|
| `web` | PHP 8.2 / Apache 2.4 | 8080 |
| `db_mysql` | MySQL 5.7 | 3307 |

## Deployment

Every franchise partner's server deploys automatically via its **own Coolify instance** on every push to `main` (each connected through Coolify's GitHub App git source):

1. Coolify rebuilds the image from the pushed commit.
2. `docker/entrypoint.sh` clears Magento runtime cache, then runs `migrations/apply.php` (with retry/backoff while the DB comes up).
3. If migrations fail, the container exits non-zero so Coolify keeps the previous container — traffic is never served against a stale schema.
4. Build timestamp is written to `/version.txt`; public migration status at `/media/migrations-status.json`.

User-uploaded media (catalog product/category galleries) is served from **Cloudflare R2**; theme-baked assets ship inside the image.

> **Note for contributors:** never `git push` until localhost is verified error-free — production redeploys on every push. Lint changed PHP, confirm rewrites instantiate, hit affected routes, and **dry-run new migrations through `migrations/apply.php`** (not the `mysql` client) before pushing.

### Security

- The image ships the repository into the web root, so the root `.htaccess` returns **404 for repo internals** (`seed/`, `docs/`, `docker/`, `scripts/`, `migrations/`, `vendor/`, dot-directories, `*.md` / `*.yml` / `*.lock` / `*.sh` / `*.sql`) and directory listings are disabled. A new top-level file or folder is public unless it matches those rules. Local work output (`output/`) and runtime debug files (`media/health.json`, `media/flat-url-debug.json`, `media/migrations-reports/`) are gitignored so they never reach the image.
- This repository is public: **never commit credential values** — not in migrations, seeds, docs or config. `scripts/provision/build-country-seed.sh` strips secret config paths and verifies the dump before writing it.
- A **weekly security scan** (`security-scanner` agent, scheduled locally) writes a Word assessment report to `security-assessment/`. That folder is gitignored and excluded from the image; reports are never published.

## Contributing

1. Fork the repository
2. Create a feature branch: `git checkout -b feature/my-change`
3. Make your changes and verify locally (lint + route checks + migration dry-run)
4. Commit and open a Pull Request

Issues and feature requests are welcome via [GitHub Issues](https://github.com/alfredang/ai-mms/issues).

### Shared AI-assistant tooling (`.claude/` + `.codex/`)

This repo ships its **AI coding tooling in-repo** so every team member uses the same
setup. Committed and ready to use after a clone:

- **`.claude/skills/`** — domain skills (`openmage-code-reviewer`, `openmage-module-developer`,
  `openmage-frontend-developer`, `backend-design`, `seo-audit`, `marketing-seo-audit`, `lead-magnets`, `add-country-store`, `trainer-profile`,
  `recommended-courses`, `linkedin-posts`, `malaysia-blog`, `mysql`, `web-accessibility`,
  `cybersecurity-analyst`, …).
- **`.claude/agents/`** — specialised subagents (security auditor, `security-scanner`, caching/speed optimiser,
  mysql tuner, admin-design-consistency, site-health-checker, `newsletter-designer`, …).
- **`.claude/rules/`** — standing project rules loaded into every session (`seo-meta.md`: the
  title / description / keyword standard for SG, MY and GH course + category pages).
- **`.claude/hooks/`** — pre/post-tool hooks (PHP lint-on-edit, web-health,
  leads-capture and newsletter-flyer verifiers, git-push gate) wired via `.claude/settings.json`.
  The push gate's approval marker `.claude/.push-approved` is local-only and gitignored.
  Course guardrails (2026-11-20): `course-change-guard.py` asks the admin to approve any edit,
  migration or command that disables or hides a course or gives the LMS availability sync a
  write to the catalogue; `registration-gate-on-edit.sh` rejects code that closes registration
  on an enabled course.
- **`scripts/audit/`** — catalogue rule checks run inside the web container:
  `check-active-courses-visible.php` (every enabled course is visible),
  `check-active-courses-registrable.php` (every enabled course allows registration; both take
  `--fix`) and the static `check-registration-open.sh`. The LMS availability sync
  (`/courses/api_availability`) is information-only: it cannot change a course, and emails the
  approver when an SSG status changes.
- **`.claude/commands/`** + **`.claude/memory/`** — slash commands and shared project memory notes.
- **`.codex/`** + **`AGENTS.md`** — the Codex-CLI counterparts of the same guidance.

`CLAUDE.md` / `AGENTS.md` are the behavioural guardrails both assistants load automatically.

## Developed By

**Tertiary Infotech Academy Pte. Ltd.**
🌐 [tertiarycourses.com.sg](https://www.tertiarycourses.com.sg/) · ✉️ enquiry@tertiaryinfotech.com · ☎️ +65 6100 0613

## Acknowledgements

- [OpenMage LTS](https://www.openmage.org/) — the maintained Magento 1 fork this platform is built on
- [Infortis Ultimo](https://infortis.github.io/) — storefront theme
- SkillsFuture Singapore (SSG), IBF, and HRD Corp — funding frameworks the catalogue aligns to

---

<div align="center">

**🤝 Bring this academy to your country** — [apply to become a franchise partner »](https://www.tertiarycourses.com.sg/franchising-application.html)

⭐ **Star this repo if you find it useful!**

</div>
