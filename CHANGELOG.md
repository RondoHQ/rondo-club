# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Changed

- Rebuild all membership fees in batches after a new season or "Herberekenen". The contributie overview, its sidebar badge, the bulk invoice check and the recalculation read household addresses and fee fields once and store fees together, instead of searching the whole club for every youth member. Amounts are unchanged.
- Long tables, such as Nog te factureren, Contributie and Facturen, respond much faster to ticking, sorting and filtering. They draw the first 100 rows and add the rest while you scroll. Totals, exports, bulk actions and printing still cover every row.
- Keep volunteer eligibility, exemptions, duty progress and relationship checks after changes that cannot affect them, such as a nickname, photo, task or invoice. Every other change to a person, also through synchronisation or import, still refreshes them, and duty progress now follows such a change immediately.
- Calculate volunteer overviews from only the fields they need, so large clubs no longer run out of memory.
- Cache duty progress for all displayed households together and refresh it when shifts or credited duties change.
- Fetch page data and team names earlier and show pages as soon as their code is ready.
- Keep unchanged JavaScript files cached across releases.
- Prepare the daily reminder email from this week's birthdays only, instead of loading and access-checking every member first.
- Check for ended positions once a day by loading only the people who can have one, instead of the whole club at once.
- Load only the needed position columns for the people filter "Spelactiviteit zonder team" and reuse the outcome until a record changes, so the list also opens for very large clubs.
- Keep the cached Kaderlijst and the member counts of teams and committees after changes that cannot affect them, such as a birthdate, VOG date, fee or task. Direct changes to a relevant field now also refresh the Kaderlijst immediately.
- Publish and generate volunteer proposals much faster. Each assignment is still checked against the current person and shift inside the shift lock, without calculating the whole club again for every row.
- Send performance measurements and error reports after the member has received the response, so a slow or unreachable monitoring service no longer delays the app. Performance measurements pause for a minute when the service is slow; error reports are always attempted.
- Select invoices for the daily payment reminders with separate simple queries. The same invoices are reminded, in the same order, without MySQL reading every combination of their fields.
- Linking parents and children, adding a parent and activating a guardian account no longer read every person in the club. The database first narrows the search to people who may match, after which the same exact checks apply.
- Siblings and people sharing an e-mail address are now always processed in the same order when their records were created at the same moment.

### Fixed

- Recalculate all membership fees after a change to fee categories, family discount or entry discount. Previously the old amounts stayed until someone clicked "Herbereken alle contributies".
- Settings or a recalculation for next season no longer change the family discounts of the current season.
- Save the capability matrix, a new custom role and role upgrades in one write instead of thousands. A save takes well under a second, and other users no longer briefly lose or gain rights while it runs. A save that fails now says so and leaves every role unchanged.
- "Herberekenen" by a user who only sees part of the members now also replaces the fees of the others, whose family positions it already recalculated.
- The background job that recalculates all membership fees now covers every member. It runs without a signed-in user, so access control hid everyone and it calculated no fees at all.
- Keep keyboard focus on a checkbox after ticking a row in Nog te factureren or Facturen.
- Show everyone exactly once when paging through or exporting the people list. People with the same name or sort value could be skipped or appear on two pages.
- Pages no longer keep loading when a connection silently dies: reads without an answer are sent once more after 10 seconds (60 seconds for slow reports and exports), and a page whose code never arrives reloads once.
- Opening a profile on a slow connection no longer reloads while its files are still downloading.
- Keep a slow read alive if a parallel retry fails and stop waiting after a further timeout.
- Load the small version of member photos in people lists, team and committee pages, search, tasks and volunteer overviews. Photo addresses were encoded for HTML inside JSON, so browsers dropped the requested size and downloaded every original.
- Keep all parameters in feedback and website links that contain an ampersand.
- Let only one request at a time change the same shift or work on volunteer proposals. Simultaneous requests could both pass the lock.

## [35.194.4] - 2026-12-24

### Changed

- Update mPDF, the Google API client, Tailwind CSS, React Refresh linting and wp-browser.
- Verify that invalid seasons leave all manual exemption fields absent.

## [35.194.3] - 2026-12-24

### Fixed

- Exclude the retired native app directory from release archives and files carried forward from earlier deployments.

## [35.194.2] - 2026-12-24

### Removed

- Retire the native iOS and Android pilot, its WordPress adapters and its build checks. The installable web app and Apple and Google Wallet passes remain available.

## [35.194.1] - 2026-12-24

### Changed

- Update PHP monitoring to Sentry 5 and use its isolation scope for REST spans.
- Pair React and React DOM 19.3.1 in the mobile client and refresh the pinned Node and PHP setup actions.

## [35.194.0] - 2026-12-24

### Added

- Administrators can see unique accounts and successful logins per day for the last 30 days under Beheer → Gebruikers. Account switches are excluded.

## [35.193.14] - 2026-12-24

### Changed

- Update Mollie, Lettermint, spreadsheet exports, VOG PDF support, Lucide icons, mobile React Query and lint-staged.

## [35.193.13] - 2026-12-24

### Security

- Require two-factor login for demo administrators and isolate code delivery from showcase email.
- Extend Dependabot coverage to mobile and the VOG reader.

## [35.193.12] - 2026-12-24

### Security

- Update the isolated VOG document reader to pypdf 7.4.2.

## [35.193.11] - 2026-12-24

### Security

- Update vulnerable dependencies in the Club build and mobile app, including Sharp, React Router and Capacitor.

## [35.193.10] - 2026-12-24

### Maintenance

- Sign the production release inventory after deployment checks pass so the host can verify routine file changes.

## [35.193.9] - 2026-12-24

### Fixed

- Correct the mobile lockfile's bplist-creator version to match the existing archive, integrity checksum and Capacitor dependency tree.

## [35.193.8] - 2026-12-24

### Maintenance

- Remove unused clsx and rollup-plugin-visualizer dependencies from the Club build.

## [35.193.7] - 2026-12-24

### Fixed

- Remove unshared private attachments and image sizes when Sportlink deletes a verified member photo. Retry incomplete file cleanup without removing a replacement photo.

## [35.193.6] - 2026-12-24

### Security

- Check changes for credentials with Gitleaks before production deployment.

## [35.193.5] - 2026-12-24

### Fixed

- Allow Sync to remove a verified Sportlink profile photo once, preserving manual photos, unknown imports and shared media.

## [35.193.4] - 2026-12-24

### Fixed

- Use the season taxonomy's assignment capability when Sync creates a season for discipline cases.

## [35.193.3] - 2026-12-24

### Fixed

- Allow the authenticated Sync service through the team and committee section checks before REST callbacks run.

## [35.193.2] - 2026-12-24

### Security

- Limit the dedicated Sync account to its approved application password, REST routes and HTTP methods. Disable interactive login for that account.

## [35.193.1] - 2026-12-24

### Security

- Deploy the administrator two-factor policy with the other must-use plugins. Demo logins remain unchanged.
- Restrict the Rondo Sync application password to the configured sync server address.

## [35.193.0] - 2026-12-22

### Added

- Let event managers edit the terms shown at ticket checkout per event. Events without their own text keep the standard text.

## [35.192.0] - 2026-12-21

### Added

- Show received payments that do not match what was owed on the invoice, with a button to mark them as handled. Reminders and installment emails for that invoice pause until then.

### Changed

- Share calculated volunteer obligations, exemptions and statistics between requests until data changes. Volunteer pages, the fee list and the IVA list load faster and use much less memory.
- Reuse an open payment link when the amount is unchanged, archive replaced links and keep recognising payments made through them.
- Limit task lists, account search and message details to what each role needs. Staff see their own and assigned tasks on a person's timeline.
- Update PHP and JavaScript dependencies, including the text editor.

### Fixed

- Settle an invoice or installment only when the received amount matches what is owed.
- Ask Mollie to retry a notification when the payment could not be checked.
- Prevent two simultaneous requests from creating the same invoice number or a second payment link.
- Retry ticket emails that were interrupted while sending.
- Close the other open links once an installment or invoice has been paid.
- Create a new payment link before a reminder when the previous link was closed.

## [35.191.1] - 2026-12-21

### Changed

- Load the text editor only when an editor is on screen. Tasks, invoices, newsletters, task instructions, settings and finance settings download about 120 kB less before they open.
- Share ticket stock and scanner totals between shop views, tills and scanner polls until a sale, scan or refund changes them. Stock checks refresh these totals after waiting for the inventory lock.
- Fetch related people, shifts, invoices, sponsors and tournament staff in batches instead of one query per record. This speeds up tournament staff selection, invoice lists and statistics, volunteer statistics, the shift calendar, sponsor lists and access event statistics, mostly just after data has changed.
- Check for assigned tournament entries on page load without looking up the account and address of every assignee.

## [35.191.0] - 2026-12-21

### Added

- Recover an interrupted entrance or locker scan at the same station after a reload without submitting the ticket again. Only the original operator can recover that decision.
- Show a live admission count or separate sold, issued and outstanding locker totals without loading the financial report. Duplicate scans explicitly refuse a second admission or key.

## [35.190.0] - 2026-12-21

### Added

- Scan membership and guest passes continuously by camera or keyboard scanner. Use a full-screen result with a photo, distinct sounds, optional vibration and a separate verification mode without admission.
- Check keyboard input, sound and the server with a test QR. Pause on interruption, clear visitor details after five seconds and recheck access on resume.
- Recover a match scan after a lost response using the original attempt. Continuous scanners refresh totals independently from admission decisions.

## [35.189.0] - 2026-12-21

### Added

- Configure optional two-evening bundles, time-limited discount codes with usage limits, member rates and members-only online sales. Each evening retains its own admission, stock and refund amount.
- Open paid online orders under Mijn tickets. Recipients can save individual tickets to Apple Wallet and Google Wallet with the club's existing wallet configuration.

### Changed

- Start every event with the same blank form. Removed the club-specific event shortcut and preset.

## [35.188.0] - 2026-12-21

### Added

- Assign event entrance, locker and box-office shifts per evening. Rondo Scanner accepts a camera or a keyboard scanner, records one admission or key per ticket and can recover a lost response.
- Sell at the door with separately enabled card terminal, cash and iDEAL QR payments. Share inventory with online sales, admit paid visitors directly and issue complimentary tickets from a separate guest reserve.
- Review admissions, locker collections, emergency lists and closing totals per cashier and method. Remove individual scan records after 30 days while keeping aggregate counts.
- Revoke unused tickets or cancel an evening. Track partial Mollie refunds and manual payouts separately from gross receipts, with financial write access required for refunds.

## [35.187.2] - 2026-12-21

### Fixed

- Retain the payment link description when closing expired Mollie links so unpaid reservations can release their stock.

## [35.187.1] - 2026-12-21

### Fixed

- Preserve the private, no-store cache policy on individual PDF ticket downloads.

## [35.187.0] - 2026-12-21

### Added

- Manage event sales, preview a draft and plan Early Bird rates, entry capacity and lockers per evening. Includes an optional AWC lustrum template.
- Let guests reserve and pay for multiple evenings in one Mollie checkout. Issue individual QR tickets and locker vouchers with share links and downloadable PDFs.
- Track orders, delivery, stock and revenue by event, with a separate K invoice series, payment checks, email corrections and scheduled contact data cleanup.

## [35.186.14] - 2026-12-16

### Fixed

- Match numeric account IDs against WordPress's localized string IDs so direct profile loads consume the preloaded responses without repeating the three requests.

## [35.186.13] - 2026-12-16

### Fixed

- Bundle shared profile helpers into the application entry and preload the profile page on direct visits.
- Seed the signed-in query cache from permission-checked WordPress REST responses.
- Keep the regular API path for missing data, client-side navigation and historical season selection.

## [35.186.12] - 2026-12-16

### Fixed

- Reduce the number of blocking profile modules and allow one recovery attempt for a stalled, untouched profile entry.
- Bound profile reads so React Query can retry a stalled person, shift or finance request.

## [35.186.11] - 2026-12-16

### Changed

- Limit the first batch of module preloads to the app shell so profile dependencies load separately without competing for the initial connection.

## [35.186.10] - 2026-12-16

### Changed

- Start downloading the app's static JavaScript dependencies from the document head and preload profile modules on signed-in person detail visits.
- Bundle shared Lucide icons together and load the profile task dialog and rich text editor only when a task is opened.

## [35.186.9] - 2026-12-16

### Changed

- Resolve youth shift obligations by matching the full set of linked parents without rebuilding eligibility for the entire club.

## [35.186.8] - 2026-12-16

### Changed

- Start the profile's shift and finance requests alongside the person details and load contribution history and the current fee in one response.
- Limit individual fee calculations to the matching household. Stop preparing past shifts after the two most recent valid assignments.

## [35.186.7] - 2026-12-16

### Changed

- Start person detail requests with the page module and include compact, permission-checked team, committee and relationship references.
- Load only tasks and a visible timeline count on the profile. Fetch full timeline entries, invoice links and relationship options when their views open.

## [35.186.6] - 2026-12-15

### Changed

- Bootstrap the signed-in account in the private app shell and preload person detail routes.
- Filter discipline cases by person before pagination and cache scoped results with WordPress invalidation.
- Return only the uninvoiced discipline count for the finance dashboard.

## [35.186.5] - 2026-12-15

### Changed

- Load visible names and thumbnails with the Fairplay discipline list, removing the separate browser request for people.

## [35.186.4] - 2026-12-15

### Changed

- Render preloaded pages as soon as their modules are ready to avoid the initial Suspense delay.
- Include the discipline season in account data for finance and Fairplay users and preload cases, invoice status and the names needed by the discipline list.

## [35.186.3] - 2026-12-15

### Changed

- Financiën shares the current contribution summary and sidebar counts with the dashboard queries. Forecast data loads when selected.
- Check invoice presence with only the linked person field. Keep pending invoice counts live when reusing fee rows.
- Read bulk job status on entry and refresh financial data when a running job completes. Opening a previously completed job no longer repeats the dashboard requests.

## [35.186.2] - 2026-12-15

### Changed

- Financiën requests invoice and contribution totals without downloading individual invoices or member balances.
- Facturen loads only the selected status and the fields used for display, filters, bulk actions and CSV. Changing status clears the selection to keep hidden drafts out of bulk actions.
- Start financial queries alongside the page modules for users with finance access.

## [35.186.1] - 2026-12-15

### Changed

- Contributie loads fee rows and linked membership and discipline amounts in parallel. The member table reuses the billing method from the fee list and waits for both sources before displaying totals.
- Batch-read the required fields and reuse current fee rows for up to one minute within the viewer's record scope, season, day and fee rules.

## [35.186.0] - 2026-12-15

### Changed

- Start the account check alongside the app download. Preload page modules on navigation intent, along with team counts and people list preferences on their respective routes.
- Load Mijn team contacts alongside the page module after authorization. Keep contacts out of speculative requests.
- Replace full dashboard and separate VOG and discipline lookups in the sidebar with one scoped counters request.
- Precompute membership and VOG summaries in WordPress for active board viewers with a persistent object cache.

## [35.185.1] - 2026-12-15

### Changed

- Dashboard tasks load related people after sorting and limiting the list. VOG checks and shift counts load referenced posts in batches.
- The directory resolves shared children together. Mijn team batches parent contacts for players whose contacts the viewer may see.

## [35.185.0] - 2026-12-15

### Added

- The people directory can request a compact response with list_columns. Requests without it and CSV exports keep the full field set.

### Changed

- The directory reuses common pages for up to one minute within the same user, query and field permissions. Post and term edits invalidate the cached pages.
- Dashboard membership, VOG and anniversary summaries and available job titles reuse scoped results. Volunteer anniversaries load just the stored dates before looking up missing history.
- Mijn team skips expired assignments before loading profiles. Roster photos are loaded in batches.

## [35.184.3] - 2026-12-15

### Changed

- Team lists fetch only displayed fields. Player and staff counts use compact memberships indexed per person, check end dates on each calculation, and fall back to work history until the index is ready.

## [35.184.2] - 2026-12-15

### Changed

- Users with other visible menu items can collapse the Persoonlijk section. It stays open when it is the only section.

## [35.184.1] - 2026-12-15

### Changed

- Task dialogs search members on demand in pages of 25. Relationship and work history references are fetched in batches.
- Team and committee selectors request only displayed fields. Compact person responses skip account lookups.
- Team access and room booking narrow candidates by team. Member counts and role lists read selected work history fields, with short-lived counts scoped to the user and post updates.

## [35.184.0] - 2026-12-15

### Added

- People REST requests can opt into `person_summary` with `_fields` for name parts and a thumbnail.

### Changed

- Tuchtzaken requests only the case fields, person summaries and team activities it displays. Invoice checks read only the case references from invoice lines.
- Team, committee, volunteer role and parent lookups share indexed queries for numbered fields. The existing pattern lookup remains available for unusually long histories.

## [35.183.3] - 2026-12-15

### Changed

- Mijn team looks up team assignments by indexed work history keys while checking current roles and contact permissions on every request.

## [35.183.2] - 2026-12-15

### Changed

- The paying-member badge now reads selected membership and work history fields on a cache miss. Expired fees and new matches still go through the full fee calculation.

## [35.183.1] - 2026-12-15

### Changed

- The board dashboard reads only five fields for membership totals and skips volunteer anniversaries it does not display.
- The paying-member badge reuses counts for up to five minutes per user and visible member set. Post changes, fee rules and date changes invalidate the count.

## [35.183.0] - 2026-12-15

### Added

- Finance readers can request just the number of open invoices or paying members through `/invoices/open-count` and `/fees/paying-count`.

### Changed

- The sidebar uses the new counts instead of downloading full finance lists. It skips hidden badges and the unused VOG expiry request.
- Batch reads for parent filtering and fee eligibility, and reuse metadata when reading numbered repeater fields.

## [35.182.4] - 2026-12-15

### Changed

- Speed up the people directory by reading metadata once per record, skipping unnecessary joins when counting people and loading sponsor logos only for relationship details.

## [35.182.3] - 2026-12-15

### Changed

- Load posts and metadata in batches for each page of the people list and reuse field definitions across records in the same request.

## [35.182.2] - 2026-12-15

### Changed

- Reuse the Dutch name collator and euro formatters to speed up sorting and displaying large lists.

## [35.182.1] - 2026-12-14

### Fixed

- Match registrars can find and register active members with a previous playing role as guests, without changing current team rosters or profile access (#16917).

## [35.182.0] - 2026-12-14

### Added

- Trainingsschema has a read-only weekly list of all teams, with a filter for full and partial cancellations. Match affairs, canteen managers and team staff can find it under Voetbal. Existing editing and cancellation permissions are unchanged (#16900).

## [35.181.2] - 2026-12-14

### Fixed

- The ALV voting dialog now advances to the next unanswered question only after the server confirms the vote. Members can resume without skipping questions or repeating votes.

## [35.181.1] - 2026-12-13

### Changed

- Accommodation managers can view and manage the sportpark calendar from a standalone menu item without gaining access to other board features.

## [35.181.0] - 2026-12-13

### Added

- Administrators can select a finance user to notify when a match registration is completed and configure the recipient for Nmbrs exports. Finance managers can confirm and send the stored payroll file once per closed batch.
- Board members can add color-coded events to the sportpark calendar without blocking volunteer shifts.
- Volunteer coordinators can correct started and completed shifts with a reason and an explicit credit decision. Corrections retain the signup history and send no cancellation email.

### Changed

- Sportpark closures show the 48-hour credit outcome per shift before confirmation and report sent emails, credited signups and delivery problems afterwards.

## [35.180.0] - 2026-12-13

### Added

- Volunteer coordinators can mark and undo no-shows on a shift, add an internal note and search the no-show list. The original signup stays available for attendance history.
- Match payment files prefill the editable club account holder and IBAN from the default manual payment account for finance managers.

### Fixed

- Assigned match registrars can select current team players, search for active guest players and save participation without general access to personal profiles.

## [35.179.2] - 2026-12-09

### Fixed

- Upload tournament program PDFs as multipart files so they are saved and included in participant emails; reject files accidentally serialized as JSON.
- Show the program message, PDF booklet, and program link on participants' tournament pages.
- Include current club-wide tournament coordinators in the Toernooien committee roster while preserving existing contact permissions.

## [35.179.1] - 2026-12-04

### Fixed

- Keep the sidebar account switcher available when the dashboard has older user data cached.

## [35.179.0] - 2026-12-04

### Changed

- Limit account switching to linked children under 18 who share the parent's confirmed email address. Parents can return to their own account from the switched session.

### Added

- Let parents create an account for an eligible child directly from the account switcher.

## [35.178.17] - 2026-12-01

### Fixed

- Show Wedstrijdvergoedingen to assigned match registrars and open their registration tab by default, using their existing team permissions without granting financial or general staff access.

## [35.178.16] - 2026-11-30

### Changed

- Submit ALV votes directly from the vote button without an extra confirmation dialog.
- Use white text on a dark gradient for the ALV vote submission button.
- Remove the automatic list of PDF attachments below ALV page content.

## [35.178.15] - 2026-11-30

### Added

- Support a custom ALV voting button label and improve the button contrast with white text.

## [35.178.14] - 2026-11-30

### Fixed

- Render the correct control for each ALV voting shortcode.

## [35.178.13] - 2026-11-30

### Changed

- Place the ALV voting button in WordPress page content with the alv_stemknop shortcode and remove the duplicate meeting heading and date.

## [35.178.12] - 2026-11-30

### Changed

- Open the meeting directly from ALV when there is exactly one upcoming meeting.

## [35.178.11] - 2026-11-30

### Added

- Show the aggregate ALV voting totals above the attendance register on the secretary page.

## [35.178.10] - 2026-11-30

### Changed

- Show aggregate interim totals for secret ALV votes to ALV managers.

## [35.178.9] - 2026-11-30

### Added

- Show ALV managers interim totals for open non-secret questions. Secret questions show turnout until voting closes.

## [35.178.8] - 2026-11-30

### Fixed

- Show the voting button and a read-only voting dialog in the published ALV preview.

## [35.178.7] - 2026-11-30

### Changed

- Navigate ALV documents through inline links, link the meeting title to its front page, and display protected PDFs in the browser.

## [35.178.6] - 2026-11-28

### Fixed

- Improve voting question readability on the white ALV voting surface in both color modes.

## [35.178.5] - 2026-11-28

### Added

- Return an open ALV voting question to draft before the meeting if no ballots were cast.
- Offer a voting dialog at the top of the ALV to complete open questions one at a time.

## [35.178.4] - 2026-11-28

### Changed

- Open all draft ALV questions together when the approved meeting is published before its scheduled start.

## [35.178.3] - 2026-11-28

### Added

- Let ALV managers reorder voting questions using up and down buttons.

## [35.178.2] - 2026-11-28

### Added

- Edit draft and open ALV questions until the first ballot, with stale ballot and edit protection.

## [35.178.1] - 2026-11-28

### Added

- Let ALV managers delete draft voting questions before they are opened.

### Changed

- Close all online votes automatically when the ALV starts and include ballots cast with an active membership at the time of voting.

## [35.178.0] - 2026-11-28

### Added

- Choose a front page for each ALV and insert voting on any ALV document using `[alv_stemmingen]`.

### Changed

- Render ALV documents on a white paper surface with more reading space.

## [35.177.2] - 2026-11-28

### Fixed

- Keep the published ALV document preview focused on member-facing content while navigating the page tree.

## [35.177.1] - 2026-11-28

### Fixed

- Show the latest saved ALV draft in Rondo to WordPress administrators, with a toggle for the published member view.
- Persist protected audit-report links in WordPress when the replacement PDF is added.

## [35.177.0] - 2026-11-28

### Added

- Hierarchical WordPress editing for ALV documents, with private PDF attachments and a single approved release for the whole meeting.
- A permission-controlled secretary dashboard for attendance and participation per ballot.

## [35.176.0] - 2026-11-28

### Added

- Members-only ALV pages under Personal, with version-specific approval before publication.
- Configurable ALV starts, meeting-wide voter roll snapshots, and open or secret voting with one vote per person per question.
- Continuous account linking for eligible members and publication of approved voting results.

## [35.175.0] - 2026-11-22

### Added

- Admin-only “Nu synchroniseren” button on Kassaomzet to fetch recent Twelve reports outside scheduled hours, with progress, duplicate-run protection and automatic report refresh.

## [35.174.1] - 2026-11-16

### Fixed

- Include Twelve Selectie consumption and its VAT in the Businessclub billing overview and new invoices, including days with only Selectie costs. Existing invoices remain unchanged.

## [35.174.0] - 2026-11-15

### Added
- Shared survey follow-up actions linked to answers, confirmed themes or conclusions, with internal owners, deadlines, status filters and an atomic change history.
- Manually reviewed action proposals from explicit answer options or confirmed themes, processed in bounded batches without duplicate proposals for the same rule version.
- Comparisons between separate survey rounds with explicit question and answer mappings, visible denominators and percentage-point differences only for compatible measurements.

### Changed
- Survey follow-up requires both management and result permissions; proposals never send messages or create personal tasks.
- Changed questions, scales, answer groups or audiences suppress automatic round differences and show a compatibility explanation.

## [35.173.0] - 2026-11-15

### Added
- Reusable survey analysis profiles with explicit question/option mappings, combined answer filters, saved selections, response rates, and cross-tab comparisons.
- Open-answer search, confirmed themes, and reviewable keyword suggestions with counts per unique submission.
- Immutable conclusion reports with aggregate evidence, source references, correction versions, and notices when source data changes.
- Optional volunteer policy context in surveys, using the existing volunteer dashboard and permissions.

### Changed
- Survey results, analysis, and CSV exports share the same selection and question denominators; open answers and submissions load in bounded pages.
- Survey analysis changes require both survey management and result access, with revision checks protecting concurrent edits.

## [35.172.0] - 2026-11-15

### Added

- Add a volunteer policy dashboard with per-unit compliance, task coverage, outstanding obligations and an adjustable paid-staffing cost estimate.
- Preserve daily aggregate policy snapshots per season, with calculation versions and clear separation from live recalculated figures.

### Fixed

- Cap fulfilled volunteer duties at each unit’s own requirement when reporting policy compliance, so extra work cannot hide another household’s outstanding duties.

## [35.171.5] - 2026-11-15

### Fixed

- Avoid multiplicative metadata joins when locating member-photo references for media access and migration.

## [35.171.4] - 2026-11-15

### Fixed

- Apply member visibility to media metadata, media-library queries and private photo delivery, including related photos and thumbnails.
- Restrict generic WordPress comment and metadata access, sanitize historical email HTML, and disable XML-RPC.
- Enforce sensitive field write permissions, VOG volunteer scope and former-member restrictions across alternate request shapes.

### Changed

- Store new member photos outside the public web directory with random filenames and provide a resumable, checksum-verified migration for existing originals and derivatives.
- Prevent private member photos from being published as Club TV media.

## [35.171.3] - 2026-11-14

### Fixed

- Restrict communication attachments to server-owned image files and reject client-supplied paths, including recurring items and copies.
- Protect feedback workflow fields and agent attribution, bind approvals to reviewed content, and require reapproval after edits or comments.
- Restrict private IVA certificate streaming to its authenticated download route.

### Changed

- Disable the legacy unattended feedback runner before it loads credentials or launches agents.

## [35.171.2] - 2026-11-14

### Removed

- Remove production member fee snapshots from planning artifacts and ignore future snapshot files.

## [35.171.1] - 2026-11-14

### Added

- Use `{voornaam}` in survey invitation subjects and messages, including previews and test emails. The placeholder preserves the registered first name, including compound names, and falls back to “AWCer” when no first name is available.

## [35.171.0] - 2026-11-14

### Added

- Select all current, contactable members when preparing survey invitations, with recipient counts, exclusions, and shared-email deduplication.
- Write and save a survey invitation subject and message with personal placeholders, preview the branded email, and send a test to your own account before sending invitations.

### Changed

- Process queued survey emails in batches of 30 with follow-up runs every minute, keeping the hourly sweep as a fallback.
- Preserve the approved email text when invitations are queued, so later edits do not change messages waiting for delivery.

## [35.170.26] - 2026-11-12

### Fixed

- Resolve four Composer security advisories in development dependencies by updating PHP_CodeSniffer to 3.13.6 and Symfony Filesystem and YAML to 7.4.23.

## [35.170.25] - 2026-11-12

### Changed

- Update Lettermint to 3.1, Mollie to 4.0, React Router to 7.18.2, and wp-browser to 4.7.2; declare the PHP 8.2 minimum required by the installed SDKs.

### Fixed

- Preserve email bodies, headers, metadata, PDF attachments, and inline QR images with Lettermint's immutable email builder, and verify webhooks through its new API.
- Store Mollie payment-method enums as strings so invoice details and payment statistics remain readable.

## [35.170.24] - 2026-11-12

### Changed

- Update Google API Client to 2.20.1, PDFParser to 2.13.1, the color picker to 2.10.3, and Lucide icons to 1.28.0.
- Update the pinned PHP setup, Node.js setup, and artifact upload/download GitHub Actions used by CI and production deployment.

## [35.170.23] - 2026-11-11

### Fixed

- Email changes no longer apply on opening the verification link: the link opens a confirmation form and only its POST applies the change, and the old address is notified both when a change is requested and when it completes (security audit F-11).

## [35.170.22] - 2026-11-11

### Fixed

- Keep age-group scoping restrictive in global search: the scope clause is now AND-grouped against the search clauses instead of becoming an OR branch in the email, KNVB and custom field subqueries (security audit F-13).

## [35.170.21] - 2026-11-11

### Fixed

- Require administrator rights to delete feedback and to edit feedback you did not author; the read-level feedback section capability no longer grants write access to all records (security audit F-18).

## [35.170.20] - 2026-11-11

### Fixed

- Scope the /reminders REST route results through AccessControl, so full birthdates are only returned for people the requesting user may view, instead of the whole membership to every logged-in user (security audit F-17).

## [35.170.19] - 2026-11-11

### Fixed

- Send private invoice QR images through the native WordPress embeds argument and Lettermint inline attachments, including reminder emails, while retaining PDF attachments.

## [35.170.18] - 2026-11-11

### Fixed

- Replace reversible demo birthdate offsets with synthetic dates independent of the original year, month and day; preserve age-group examples and clear invalid source dates.

## [35.170.17] - 2026-11-11

### Fixed

- Store invoice PDFs and QR images in private storage outside the web root instead of public uploads, serve them only through the gated download routes, embed the QR image in invoice emails instead of referencing a public URL, deny direct access to the legacy uploads/invoices directory, and make the invoice pdf_path and qr_code_path fields read-only with contained path resolution at every read and delete sink (security audit F-08 and F-09).

## [35.170.16] - 2026-11-11

### Fixed

- Anonymize the demo export properly: birthdates are shifted by a per-person year offset, discipline charge and sanction free text is replaced with placeholders and no longer embedded in case titles, and the export default output path moves out of the web-served theme directory to rondo-private/ (security audit F-12).

## [35.170.10] - 2026-11-10

### Fixed

- Gracefully reload each site’s PHP service after atomic deployment and rollback so cached old releases cannot exhaust OPcache.

### Changed

- Document and configure the demo performance rollout with three dynamic PHP workers, 256 MiB OPcache and isolated resource limits.

## [35.170.9] - 2026-11-10

### Fixed

- Hide legacy company-only records from the relations list, its totals and CSV export while preserving their data and direct access; named contacts at companies remain visible.

## [35.170.8] - 2026-11-10

### Fixed

- Show a clear warning when registering match compensation for cup or friendly matches and disable saving; enforce the same restriction in the API, including Sportlink source checks. League and playoff matches remain supported (feedback #15065).

## [35.170.7] - 2026-11-10

### Fixed

- Speed up member list filtering, sorting, and pagination counts with a composite post ID and field-name index on the existing WordPress metadata table; retry index installation if it fails.

## [35.170.6] - 2026-11-10

### Changed

- Show “Vrijwilligersvergoeding” separately from “Betaald” in the staff badge, including both labels when a person has both compensated volunteer and employed roles.

## [35.170.5] - 2026-11-10

### Fixed

- Show differing membership end dates as a merge choice, including an explicit “Geen einddatum” option, so an old end date is not silently copied onto an ongoing membership.

- Use one explicit confirmation for person merges, including any different KNVB IDs; changes to the selected profiles or values require confirmation again.
- Ask which existing match-compensation agreements to keep when they differ, instead of combining protected agreement rows. Move unsettled match registrations with version history, and block merges that would rewrite settled compensation or duplicate participation.

## [35.170.4] - 2026-11-10

### Changed

- Search registrators by name in the match compensation settings, with keyboard selection and a clear empty result message.

## [35.170.3] - 2026-11-10

### Changed

- Configure separate Redis object caches for production and demo, shared by each site's web requests and WP-CLI; increase production to six PHP workers with larger OPcache buffers and bounded service memory.

### Fixed

- Speed up dashboard counts, recent contacts, anniversaries and tournament assignment checks with small native WordPress queries that reuse the object cache, retaining person visibility, former-member exclusions and assignment verification.

## [35.170.2] - 2026-11-10

### Fixed

- Restore AI Connector tool discovery by checking record-specific update permissions only when a record is supplied; all execution-time access and field checks remain enforced.

## [35.170.1] - 2026-11-10

### Changed

- Simplify the person profile staff badge to “Kaderlid”, adding “Betaald” only for current employment or compensated volunteer roles; omit unpaid and unclassified labels.

## [35.170.0] - 2026-11-10

### Added

- Support dated administrative duty credits for lost volunteer registrations, with a reason and source reference. Credits count once toward the correct season and player/family obligation, including automatic planner quotas, without creating a worked shift or sending email (feedback #14839).

## [35.169.3] - 2026-11-09

### Changed

- Preserve private attachment and wallet credential access rules in Nginx, including public OAuth discovery and Apple association routes.
- Move production hosting and deployment configuration to the isolated `rondo-prod` account on srv1; document the separate site accounts, scheduled WordPress jobs, and retired rollback origins.

## [35.169.2] - 2026-11-09

### Changed

- Deploy demo through its separate account on srv1, independently of production SSH settings. Clear SiteGround caches only on hosts that provide its WP-CLI command, including rollback.

## [35.169.1] - 2026-11-09

### Fixed

- Prevent automatic volunteer assignments ending after 22:00 for people younger than 18 on the local shift date. Apply the same check to candidate changes and publication of existing proposals, including overnight shifts, while allowing duties ending exactly at 22:00 (feedback #15013).

## [35.169.0] - 2026-11-09

### Added

- Manage a per-person exclusion list for automatic volunteer planning, with a reason, addition date and an explicit action to lift the exclusion. Exclusions also block candidate changes and publication of existing proposals, while other family members and the volunteer obligation remain eligible (feedback #15011).

## [35.168.0] - 2026-11-09

### Added

- Give active businessclub companies with one pass-enabled contact one shareable guest pass in Mijn gegevens, alongside the contact's personal pass. Company guest passes support Apple/Google Wallet, stop working when a second contact is added, and count once per company per home match, including after a guest or contact replacement. Companies with two or more contacts retain their personal passes without a guest pass; existing player and staff guest allowances remain separate (feedback #15010).

## [35.167.0] - 2026-11-06

### Added

- Cancel a full day of volunteer shifts from the planning calendar, with a reviewed list, optional reason, cancellation emails and the existing 48-hour credit policy. Show partial failures and missing email addresses, and retry failed requests or emails without repeating successful cancellations (feedback #14966).

### Fixed

- Select and publish individual candidates in volunteer proposals, including shifts with multiple places. Preserve the exact candidate selection across interrupted or batched publication and apply IVA confirmation only to selected candidates (feedback #14965).

## [35.166.0] - 2026-11-05

### Added

- Add a typed `rondo/update-record` MCP ability for partial canonical person, team and committee updates through the app’s REST permissions and field processing, with expected-value conflict checks and read-back of saved fields. Updates advance the record modification time used by Sportlink reverse sync.

## [35.165.5] - 2026-11-04

### Fixed

- Let volunteer coordinators explicitly confirm selected bar duty assignments without approved IVA when publishing a proposal (feedback #14859).

## [35.165.4] - 2026-11-03

### Fixed

- Define survey references as integer fields across the REST schema, PHP validation, formatting and native metadata. Normalize whole values before domain validation and reject fractions, booleans, invalid values and negative IDs without truncation. Preserve existing metadata keys and nullable clearing.

## [35.165.3] - 2026-11-03

### Fixed

- Allow saving volunteer duty types with “Geen interne enquête” selected, including clearing an existing survey, without a false validation error and incomplete duplicate duty types on retry (feedback #14863).

## [35.165.2] - 2026-11-03

### Changed

- Keep volunteers on the proposed bar duty when they still need IVA. Prefer a qualified volunteer at equal workload and show coordinators who still needs IVA. Refreshing an older draft recalculates proposed conversions (feedback #14852).

## [35.165.1] - 2026-11-03

### Changed

- For July through December, only propose volunteers with no completed, scheduled or proposed duty in the season, including across personal and family obligations (feedback #14851). From January, rank volunteers by their total completed and scheduled duties before considering IVA. An empty IVA-required bar shift can be proposed as a luik shift for a first-time volunteer, even when an experienced bar volunteer is available (feedback #14852).

## [35.165.0] - 2026-11-01

### Added

- Add reusable surveys under Communication with an editor, conditional sections and questions, required answers, immutable published versions, draft previews, duplication and closing dates.
- Add mobile public forms without login, personal single-use invitations, queued email deliveries and one reminder for non-respondents, sharing links and downloadable QR codes.
- Add separate survey management and result permissions, per-question response counts, result filters, individual responses and CSV export with spreadsheet formula protection.
- Include the complete AWC volunteer policy questionnaire as an editable template and support internal survey selection on volunteer duty types while retaining external survey links.
## [35.164.0] - 2026-11-01

### Added

- Choose an existing external address-book contact when creating a Businessclub invoice from cash-register turnover. Copy the name, invoice address, attention line, email and optional cc into editable invoice fields (feedback #14788).

## [35.163.3] - 2026-11-01

### Fixed

- Store the configured manual-invoice payment account on Businessclub invoices created from cash-register turnover, so sending can find the Mollie API key. Reject missing account configuration before creating an invoice or reserving turnover (feedback #14790).

## [35.163.2] - 2026-11-01

### Fixed

- Allow VOG reviewers to explicitly accept a different organization or function per submission, including alongside different screening codes. Each discrepancy requires its own confirmation and is recorded in the review receipt; authenticity, readable document data, date and identity checks remain required.

## [35.163.1] - 2026-11-01

### Fixed

- Allow VOG reviewers to explicitly accept different screening codes for an individual submission, recording the codes, reviewer and confirmation time. Automatic approval and all other document and identity checks remain unchanged.

## [35.163.0] - 2026-10-30

### Added

- Prefer volunteer pairs from the same team, including parents of children on the same team, among equally prioritized eligible candidates (feedback #14641). Existing assignments and open proposals count towards pairs; unmatched places keep the normal fallback.
- Include current fellow volunteers in duty assignment emails, also for custom templates without the fellow-volunteer placeholder, using the final assignments at delivery time.

## [35.162.0] - 2026-10-30

### Added

- People CSV exports now follow the visible list columns, their labels and order, including selected address, Sportlink, custom and shift-progress fields. All matching pages remain included.

### Fixed

- Keep hidden columns out of people exports, avoid unnecessary team lookups, and show an export error instead of downloading a partial file when a request fails. Treat text values beginning with spreadsheet formula characters as literal text.

## [35.161.1] - 2026-10-30

### Fixed

- Allow users with wedstrijdzaken rights to search and open the Sportlink club address book, including its Football navigation entry, without requiring all-teams access.

## [35.161.0] - 2026-10-30

### Added

- Search the Sportlink club address book by club name or city under Football, and view club contact details and officials filtered by function.
- Read Sportlink's internal JSON through the authenticated Rondo Sync service, with a visible source timestamp and a fifteen-minute WordPress cache. Access requires the existing all-teams permission; source failures never appear as empty results.

## [35.160.0] - 2026-10-30

### Added

- Classify individual staff functions as employment, compensated volunteering, unpaid volunteering or unknown from a person's Roles tab, with separate badges for people who combine employment and volunteering.
- Show current people and function counts by category, team and committee in volunteer statistics, with unclassified roles explicitly separated and people counted once within each category.
- Preserve local classifications across Sportlink role refreshes and reordering; require review for changed functions or start dates, reject stale edits and duplicate roles, and retain a private change history. Existing VOG and shift-exemption rules remain unchanged.

## [35.159.0] - 2026-10-30

### Added

- Manually remind assigned staff of outstanding tournament registrations, with an editable message and a team and recipient preview before sending.
- Recheck registrations, deadlines and current email addresses before dispatch, combine teams for shared recipients, report missing addresses, and prevent duplicate delivery when a send request is retried.

## [35.158.0] - 2026-10-30

### Added

- Cancel and reinstate an individual training date from My team, team pages, and a dated field overview. Current trainers and leaders can change their own teams; training managers can manage all teams.
- Show fully cancelled training blocks in grey and distinguish partial cancellations on shared blocks, while retaining the recurring schedule and a private audit trail.

### Fixed

- Respect dated training cancellations in today's coordinator dashboard and volunteer planning availability.

## [35.157.1] - 2026-10-30

### Fixed

- Find team names across straight, curly and keyboard-accent apostrophe variants in global search and the record-search ability, while preserving existing access restrictions.

## [35.157.0] - 2026-10-30

### Added

- Select which duties to publish from a volunteer proposal, with all duties selected by default and deselected candidates preserved for later publication.
- Keep the approved duty selection across publication batches and interrupted requests; require conversion approval only for selected duties.

## [35.156.3] - 2026-10-30

### Fixed

- Consolidate outstanding volunteer proposals into one current proposal when refreshing, so duties already reserved in an older draft no longer disappear from the latest proposal.
- Preserve valid candidate choices and manually open places, recheck changed duties, and retain superseded proposals as read-only history with a link to the current proposal.
- Keep interrupted publications recoverable and preserve existing assignments when proposals are refreshed.

## [35.156.2] - 2026-10-30

### Fixed

- Prepare and validate complete theme releases before atomically activating them, preventing missing PHP classes while deployment copies files.
- Keep each PHP request and error monitoring on the same release, preserve existing browser assets and runtime certificates, and restore the previous release if deployment verification fails.

## [35.156.1] - 2026-10-29

### Fixed

- Keep exact mailbox confirmation for account switching across logins, including activation and existing recorded email confirmations, instead of asking again each session.
- Revoke stored and session mailbox proof when its address or person-account link changes, and retain exact-address checks when switching.

## [35.156.0] - 2026-10-29

### Added

- Add “Wissel van account” for people sharing an email address, including secondary addresses and people without a family relationship. Mailbox confirmation is scoped to the current browser session; existing email login links grant immediate access to the chooser.
- Offer the existing activation flow for people without an account and recheck mailbox membership and account links before every switch.

### Changed

- Replace the session and reload permissions when switching accounts, refresh other open tabs, and stop caching private API responses across identities.

## [35.155.1] - 2026-10-29

### Fixed

- Only show the app update prompt when a fresh server check confirms a different build, preventing a waiting browser service worker from repeatedly announcing the already loaded release.
- Bypass stale version responses, clear resolved update notices, and keep a dismissed notice hidden when the worker state changes.
- Disable build-change detection when no production manifest exists instead of treating each request time as a new build.

## [35.155.0] - 2026-10-29

### Added

- Allow administrators to explicitly override different KNVB IDs when merging people, retaining the selected primary profile’s ID and recording both IDs in the merge history. Other merge blockers remain enforced.

## [35.154.1] - 2026-10-28

### Fixed

- Validate dashboard and finance counter responses before caching them, showing a retry action instead of crashing on malformed responses.
- Report only fixed response-shape, content-type, status and contract categories for invalid dashboard responses, without response bodies or personal data.

## [35.154.0] - 2026-10-25

### Added

- Generate editable volunteer duty proposals every Wednesday for four weeks ahead and earlier gaps, with coordinator approval before assignments and member notifications (feedback #14605 and #10028).
- Check qualifications, exemptions, family obligations, existing assignments, matches and training before proposing candidates; show unresolved gaps and require explicit approval for bar-to-luik conversions.
- Add a configurable proposal notification address, a reminder after two days and recoverable publication without duplicate assignments or notifications.

### Changed

- Send volunteer recruitment mail every Sunday for all seven days in the next five full weeks.
- Allow members to cancel assigned duties until 21 days beforehand and prepare replacement proposals after cancellations.

## [35.153.0] - 2026-10-25

### Added

- Show the last and next volunteer recruitment mailing rounds and aggregate delivery results on the volunteer dashboard, with a configurable recipient for one general overview per round (feedback #14603).
- Send the general overview once per round, including IVA-required open shifts and empty-period notices, while reserving delivery before sending and respecting the existing batch limit.

## [35.152.0] - 2026-10-25

### Added

- Save external invoice customer details to the address book for reuse on later invoices, preserving the full invoice address, attention line and both email recipients, and reusing identical existing contacts (feedback #14351).

## [35.151.6] - 2026-10-25

### Fixed

- Find open family volunteer obligations by a child’s name as well as a parent’s name, and clarify that “all counts” still excludes exempt and fully planned or completed obligations (feedback #14478).

## [35.151.5] - 2026-10-25

### Fixed

- Use the planned send date as the invoice date in scheduled draft PDFs, including the fallback payment deadline, while preserving the recorded date of sent invoices (feedback #14427).

## [35.151.4] - 2026-10-25

### Fixed

- Recover stale REST security tokens in existing windows after signing in again in another window, safely retrying rejected requests once without replaying actions under a different account (feedback #14600).
- Show failed member searches when assigning a volunteer shift as errors with a retry action instead of showing no matching members.

## [35.151.3] - 2026-10-24

### Fixed

- Handle dashboard preload network failures immediately, preventing an unhandled rejection before React starts while preserving the API client's retry.

## [35.151.2] - 2026-10-23

### Fixed

- Skip CLS and INP measurements in browsers without a callable `Array.at`, preventing asynchronous web-vitals errors while preserving other performance measurements, request/navigation tracing and privacy-filtered error reporting.

## [35.151.1] - 2026-10-19

### Fixed

- Add allowlisted error categories, anonymized page paths, online state and bounded HTTP status to browser diagnostics without sending raw messages, member IDs, query strings or arbitrary context.
- Recognize Vite lazy-asset failures even when the browser supplies only a generic error, while preserving normal error handling and existing issue grouping.

## [35.151.0] - 2026-10-15

### Added

- Same-origin GlitchTip transport for browser errors and performance, restricted to the configured project with payload limits, soft rate limits, and no forwarded browser credentials.

## [35.150.1] - 2026-10-15

### Fixed

- Preserve registered API operation names in performance traces and make the password-reset test independent of test-shard order.

## [35.150.0] - 2026-10-15

### Added

- Privacy-filtered GlitchTip performance measurements with bounded data volume and an independent performance disable switch.

## [35.149.5] - 2026-10-15

### Fixed
- Preserve retired frontend assets for seven days after a release replaces them, uploading new assets before build metadata so open apps can still load their pages during deployments.
- Show one Dutch update prompt and activate a waiting service worker only when the user chooses to reload, preserving other tabs and their unsaved work without deleting shared caches.

## [35.149.4] - 2026-10-14

### Changed
- Reuse successful pull-request checks after merging only when the complete Git tree matches the recorded tested tree; run all checks again for changed code, missing evidence, direct pushes, and manual runs.

## [35.149.3] - 2026-10-14

### Changed
- Run PHP tests in three groups balanced by measured duration, with isolated WordPress/MySQL environments, automatic inclusion of new test files, and a required combined success check before deployment.

## [35.149.2] - 2026-10-14

### Fixed
- Verify newsletter exports against the HTML acknowledged by Laposta, accepting its emoji encoding and HTML processing while still checking the saved campaign content and audience independently.

## [35.149.1] - 2026-10-14

### Changed
- Build production releases alongside CI checks, while keeping deployment gated on all checks and preserving the rebuild-and-deploy rollback flow.

## [35.149.0] - 2026-10-14

### Added
- Allow newsletter editors to explicitly confirm overwriting a changed or uncertain Laposta draft while retaining review, audience, delivery-state and export verification checks.

## [35.148.3] - 2026-10-13

### Fixed
- Load the role dashboard task window only when opened and contain loading or rendering failures within a closable message, keeping the dashboard available.

## [35.148.2] - 2026-10-13

### Fixed
- Show and retain specific Laposta import warnings, including affected image and stylesheet addresses, so newsletter editors can identify and fix the problem after reloading.

## [35.148.1] - 2026-10-12

### Fixed
- Prevent AWC 1 agreement and monthly compensation screens from stalling on large person metadata collections while preserving pending agreements and access filters.

## [35.148.0] - 2026-10-12

### Added
- Manage dated AWC 1 compensation agreements with payroll personnel numbers on the match compensation page, protected by financial permissions and person access.
- Export the full eligible payroll roster as an Nmbrs XLSX and guest compensation as separate SEPA payments (€20 per match plus €30 per point).
- Track immutable exports and external processing separately for each route, including partial corrections and explicit evidence of reversed payments before changing routes.

### Changed
- Show missing agreements and retention settings before closing a month; let the treasurer enter effective dates and review affected open months.
- Require confirmation of the payroll trial import and correction procedure before the respective payroll exports; preserve historical batches and downloaded files.
- Include concise match registration instructions for registrators.

## [35.147.0] - 2026-10-12

### Added
- Self-hosted GlitchTip reporting for React errors, failed API requests and PHP fatal errors, with member data removed before transmission.
- Private sourcemap uploads and release metadata for actionable frontend stack traces.

## [35.146.1] - 2026-10-10

### Fixed
- Exclude the Verenigingsbreed container for club-wide roles from Mijn commissies and its access grants.
- Show the Mijn commissies title in the page header.

## [35.146.0] - 2026-10-10

### Added
- Add Mijn commissies with current committee members and roles, and contact details available only to each committee's active chairperson. Access follows current membership and chairperson assignments.

### Fixed
- Keep weekend recruitment planning tests independent of elapsed fixture dates.

## [35.145.1] - 2026-10-08

### Changed
- Clarify VOG upload, approval and review text by spelling out Justitiële Informatiedienst (Justid).

## [35.145.0] - 2026-10-07

### Added
- Add an optional feedback form notice with administrator-editable title, text and clickable membership contact email in club settings.

## [35.144.11] - 2026-10-07

### Fixed
- Give showcase Club TV slides and other visible copy realistic club content, and import bundled sponsor and SV Voorbeeld logos as WordPress attachments.

## [35.144.9] - 2026-10-07

### Fixed
- Add demo-only `wp rondo demo import --refresh` to clear manifest-owned relationships and shift assignments before replacing the showcase, while preserving deletion guards and unrelated records.

## [35.144.8] - 2026-10-07

### Fixed
- Use the configured club name in sponsor roles, digital and Wallet passes, admission labels, validation errors and Club TV help, while preserving stored sponsor role values and AWC-specific schemes.

## [35.144.7] - 2026-10-07

### Fixed
- Preserve surname prefixes in family-discount names on person profiles, including existing cached fee responses, using shared name formatters.
- Include surname prefixes in linked-person responses, account display names, email follow-up titles, photo uploads, and CLI name matching.

## [35.144.6] - 2026-10-07

### Fixed
- Share Dutch gender labels between the team list and detail page, showing "Onbekend" for unmapped values instead of raw English.

## [35.144.5] - 2026-10-07

### Fixed
- Seed the native home flag consumed by team match labels and subscription calendars.

## [35.144.4] - 2026-10-07

### Fixed
- Include distinct trainer and team-leader examples and correct home/away flags in fictional team programmes.

## [35.144.3] - 2026-10-07

### Fixed
- Use the supported Teamspeler role in fictional work history and player settings so each showcase team reports its 16 players correctly.

## [35.144.2] - 2026-10-07

### Fixed
- Explicitly grant the demo showcase account volunteer access so customized or older board roles do not hide volunteer features.

## [35.144.1] - 2026-10-07

### Fixed
- Align fictional tournament entries with the supported open/submitted states and derive the showcased unpaid/paid states from their linked invoices.
- Keep unrelated households separate, include a three-child family, and generate fresh private guest-share links through the normal slot service.

## [35.144.0] - 2026-10-07

### Added
- Reproducible fictional SV Voorbeeld demo dataset with 214 people and linked scenarios for members, volunteers, finance, sponsors, training, rooms, tournaments, communication, Club TV, clothing, entry control, and canteen reporting.
- Demo-only version 2 fixture import with relative dates, canonical native fields, validated references, and a read-only `--dry-run` preflight before cleanup.

### Changed
- Showcase refreshes clean newer modules in bounded batches, preserve upgrade state and login credentials, and link the demo account to a fictional member with Rondo showcase permissions.
- Block outbound WordPress email while the fictional showcase is active; require a clean import so existing payment configuration is removed.

## [35.143.1] - 2026-10-06

### Fixed
- Prevent concurrent membership-pass legacy cleanup requests from exhausting database and PHP workers by marking the migration before a single bulk metadata deletion and clearing the metadata cache.
- Preserve the completed membership-pass cleanup flag during demo data refreshes.

## [35.143.0] - 2026-10-06

### Added
- Request a newsletter testmail from Rondo through Laposta to one entered email address, after checking that the exported draft is current and has not been changed, scheduled or sent in Laposta.

## [35.142.4] - 2026-10-06

### Fixed
- Keep newsletter lists compact and consistent in the editor, preview and exported HTML by removing stacked list padding and paragraph margins inside list items.

## [35.142.3] - 2026-10-06

### Changed
- Give newsletter headings consistent, more natural spacing of 24px above and 8px below in the editor, preview and exported HTML.

## [35.142.2] - 2026-10-06

### Fixed
- Match newsletter editor spacing around headings to the preview and exported HTML, including headings after paragraphs and lists.

## [35.142.1] - 2026-10-06

### Fixed
- Add consistent automatic spacing above and below newsletter images in the editor, preview and Laposta export, without requiring empty paragraphs.

## [35.142.0] - 2026-10-06

### Added
- Upload and insert images in the newsletter editor, preserving them in saved drafts, previews and Laposta exports with responsive email styling.

## [35.141.4] - 2026-10-06

### Fixed
- Hide recurring-series controls without rendering stray zeroes when a communication planning item has no series.

## [35.141.3] - 2026-10-06

### Fixed
- Determine installment invoice arrears and the displayed deadline from the next unpaid installment instead of the original invoice deadline, and repair stale overdue statuses on invoice reads, payment confirmations and daily installment processing.
- Keep overdue installment plans eligible for scheduled installment emails and reminders.

## [35.141.2] - 2026-10-05

### Fixed
- Allow coordinators to upload their own VOG from their profile even when their person record falls outside their assigned age groups or teams.

## [35.141.1] - 2026-10-05

### Fixed
- Make blue section headings readable on dark backgrounds, including the canteen activity and revenue comparison panels.

## [35.141.0] - 2026-10-05

### Added
- Kassaomzet margins by product, using dated purchase prices, sale-price history and editable ingredient quantities with explicit review statuses.
- Private purchase invoice storage, reconciled Van Altena PDF previews and replay-safe imports, plus manual purchase-price entry and protected source downloads.
- Finance permission checks and revision checks protect costing edits; unreviewed quantities, packaging changes and missing recipes keep margins unknown.

## [35.140.0] - 2026-10-05

### Added
- Coordinators can record extra helpers on finished volunteer shifts, even above planned capacity and without current certificate or pool requirements; historical registrations count toward completed duties and canteen staffing without sending signup emails.
- Historical shift lookup, visible retrospective registration labels and auditable corrections preserve the originally planned capacity.

### Changed
- Canteen staffing labels include both planned volunteers and helpers registered afterwards.

## [35.139.3] - 2026-10-05

### Fixed
- Remove the misleading incomplete-programme message from canteen match details.

## [35.139.2] - 2026-10-05

### Fixed
- Classify teams below O23 as youth and O23 or older as seniors, including Sportlink names using zero instead of O; existing match archives follow the corrected rule immediately.

## [35.139.1] - 2026-10-05

### Fixed
- Preserve usable historical fixtures when Sportlink includes records without a date or opponent; these incomplete source windows cannot become complete comparison days.

## [35.139.0] - 2026-10-05

### Added
- Kassaomzet: Drukte & bezetting combines hourly food, drink and mixed purchases, product revenue and deduplicated scheduled kantine staffing.
- Validated basket imports reconcile to daily product revenue, count split payments once and keep corrections separate from purchases.
- Durable Sportlink matchday archives distinguish actual home fixtures, activities, cancellations and other venues, including the exact AWC and O23-1 teams.
- Median revenue comparison requires five complete same-weekday days with similar fixture counts and matching first-team home status; missing history remains explicit.

## [35.138.1] - 2026-10-04

### Fixed
- Show only users with actual team assignments as registrators in match compensation settings; missing assignments no longer become a spurious team ID of zero.

## [35.138.0] - 2026-10-04

### Added
- Opt-in match registration for AWC 1 and JO23-1 in season 2026-2027, with assigned team registrators, explicit selection statuses, guest players and Sportlink source checks.
- Financial month previews, immutable settlements, confirmed Nmbrs names and CSV counts, and multi-recipient Rabobank SEPA exports using the shared credit-transfer service.
- Versioned corrections, differences against previously processed months, manual handling of overpayments, and replay-safe writes and downloads.
- Read-only previews and resumable imports of prepared, explicitly mapped spreadsheet registrations.

### Changed
- Serialize bank-detail changes with month closure so exported accounts match the confirmed settlement.

## [35.137.0] - 2026-10-04

### Added
- Select an individual product group in the line chart; graph, totals, exact-value table and period comparison follow the selection.

## [35.136.0] - 2026-10-04

### Added
- Private IBAN and account-holder fields on people, editable through Mijn gegevens and by authorized financial managers.
- Bank field validation, independent access controls and value-free local change audit.

### Changed
- Share Rabobank SEPA validation and XML generation between credit invoices and upcoming multi-payment exports, preserving existing credit export behavior.

## [35.135.0] - 2026-10-04

### Added
- Product-group line charts in Omzetontwikkeling, with separate colored and patterned lines, daily/monthly grouping and shared-scale period comparisons.

## [35.134.2] - 2026-10-04

### Changed
- Default Omzetontwikkeling to the current month through today.

## [35.134.1] - 2026-10-04

### Fixed
- Hide payment instructions, bank details and payment QR codes on credit note PDFs (feedback #13327).

## [35.134.0] - 2026-10-04

### Added
- Stacked product-group area charts in Omzetontwikkeling for Eten, Drank and Entree, including VAT and no-sale, with unassigned amounts visible and Merchandise/Overig listed separately.
- Individual product trends by amount or quantity, with daily/monthly grouping, shared-scale period comparisons, keyboard selection and exact-value tables. Missing reports remain gaps and selected products persist across date changes.

## [35.133.1] - 2026-10-04

### Fixed
- Exempt the shared family volunteer duty when a child has any active volunteer role, including club referees, committee members and other team support roles. Apply the exemption to both parents and all children in the same family duty.

## [35.133.0] - 2026-10-04

### Changed
- Exclude Merchandise and Overig from cash revenue summaries, daily/monthly trends and period comparisons using reconciled product allocations; keep original VAT records and invoicing amounts intact.
- Hide empty classification prompts and show Entree, Overig and Merchandise product categories only for positive amounts.

## [35.132.1] - 2026-10-04

### Fixed
- Save Mollie payer names and bank accounts per installment, including membership fees paid in one go, and prefill credit SEPA exports when the paid installments identify one valid account. Different payer accounts require manual recipient verification.

## [35.132.0] - 2026-10-04

### Added
- Compare cash revenue periods against the previous year or a custom date range, with aligned day/month series, totals and euro/percentage differences. Missing reports stay unclassified as zero, and unequal durations and provisional data remain explicit.

## [35.131.0] - 2026-10-04

### Added
- Overig and Merchandise product categories in cash revenue reporting and classification.

### Changed
- Rename Food to Eten and Non-food to Drank while preserving existing product assignments; category choices now come from the server.
- Show Twelve's accounted no-sale amount separately from original product value when deposit allocation changes it.

## [35.130.1] - 2026-10-04

### Fixed
- Keep the selected revenue period and amount visible beside its chart point, and use rounded currency scale labels.
- Clear the schedule's saved confirmation when settings are edited again.

## [35.130.0] - 2026-10-04

### Added
- Administrator settings for each club's Twelve synchronization windows, including the closing sync at midnight.
- Clickable revenue chart points with persistent period and amount details, keyboard navigation, and vertical date labels across the selected range.

## [35.129.0] - 2026-10-04

### Added
- Assigned tournament staff can register extra teams before the internal deadline, including after payment. Each supplement has its own invoice and persistent payment link, while the original registration and payment remain intact.

### Changed
- Group supplemental registrations under their Rondo team with separate payment statuses, correct team/player totals and labelled exports. Supplements inherit current staff access; repeated submissions reuse the same registration and invoice.

## [35.128.0] - 2026-10-04

### Added
- Validated, idempotent Twelve browser imports into existing daily reports, with original archives, source checksums, stale-snapshot protection and invoice-claim safeguards.
- Transaction-level no-sale details, provisional current-day labels and import freshness in Kassaomzet. Historical imports preceding the original reporting period remain outside automatic billing.

### Removed
- Twelve PDF parsing, AgentMail ingestion and the daily WordPress import job; existing financial reports and private PDF archives remain available.

## [35.127.0] - 2026-10-04

### Added
- Download a Rabobank SEPA payment file from an open credit invoice, with checked recipient and club account details, execution date, and a private export record. Repeat downloads reuse the exact payment file and warn against importing the same payment twice; exporting never marks the credit as paid.

## [35.126.0] - 2026-10-04

### Added
- Select an existing external contact from the address book when creating, copying or editing a regular invoice or credit invoice. Copy company, attention, email, CC and invoice address into editable customer fields.

## [35.125.6] - 2026-10-04

### Fixed
- Hide Mijn VOG under Mijn certificaten when none of the linked member’s current roles require a VOG, respecting role and committee exemptions.

## [35.125.5] - 2026-10-04

### Changed
- Apply the dashboard sidebar and top bar design to every application page, including the mobile menu and dark mode, through shared navigation styles.

## [35.125.4] - 2026-10-04

### Fixed
- Reload the configured email subject and body when switching between a regular invoice and a credit invoice, including copied invoices with saved email text.

## [35.125.3] - 2026-10-04

### Fixed
- Keep dashboard blocks in two compact columns on wide screens when a custom block order is saved.
- Remove completed or waiting tasks from the dashboard immediately after a successful save, without waiting for a workspace refresh.
- Remove the decorative purple shape from the application header.

## [35.125.2] - 2026-10-04

### Fixed
- Show card and suspension columns only on discipline invoice PDFs; regular invoices use description and amount columns.

## [35.125.1] - 2026-10-04

### Fixed
- Size the financial season selector to its text and keep its label beside it.

## [35.125.0] - 2026-10-04

### Added
- Classify imported Twelve products as Entree, Food or Non-food in Kassaomzet. Administrators can manage the classification across historical reports; monthly shares show unassigned products separately and include VAT and no-sale.
- Email the site administrator when a Twelve report cannot be fully parsed or imported, with a report reference and a link to Kassaomzet. Repeated alerts are limited to once per report/error per 24 hours, failed emails are retried on the next import, and dry runs remain silent.

### Changed
- Day and month revenue totals and the revenue chart now include cash-register sales plus businessclub consumption billed separately. Other no-sale consumption is shown separately.

### Fixed
- Continue importing other Twelve reports after an unexpected per-report failure; keep notification failures from interrupting the import.

## [35.124.2] - 2026-10-04

### Fixed
- Parse Twelve reports with a zero-VAT column and zero-VAT products, including VAT labels joined to amounts.
- Preserve terminal totals and additional no-sale categories; reject incomplete revenue tables and incomplete or inconsistent product totals instead of importing partial reports.

## [35.124.1] - 2026-10-03

### Fixed
- Keep the financial-history invoice heading readable in dark mode.

## [35.124.0] - 2026-10-03

### Added
- Select a season in a member's financial overview, with stored contribution amounts, original invoices and linked credit notes, including former and excluded members.
- Create linked credit-note drafts with a reason, available-credit checks and safe retries.
- Calculate injury restitution from paid contribution using a treasurer-selected percentage, at least €50 costs, verified season dates and confirmed AWC conditions.

### Fixed
- Prevent credit notes from generating payment requests, receiving payment reminders or becoming overdue.

## [35.123.1] - 2026-10-03

### Fixed
- Preserve safe return destinations after password login and emailed login links so FreeScout sign-in resumes instead of opening the Rondo dashboard.

## [35.123.0] - 2026-10-03

### Fixed
- Keep played matches in the weekly dashboard by combining programme, results and cancellations; retain all cached results while Club TV still shows the latest twelve.

### Added
- Compact dashboard match list with home/away counts, day and team filters, six-match pages, and result display.
- Local-only dashboard snapshots with retrieval timestamps; preview edits remain isolated from production.

## [35.122.1] - 2026-10-03

### Fixed
- Preserve the dashboard logo’s natural proportions and give it more surrounding space.

## [35.122.0] - 2026-10-03

### Changed
- Give role dashboards the Rondo website's Figtree typography, navy navigation, mint selections and violet controls, with matching dark and mobile styles.
- Organize the default board dashboard into an action column and compact celebrations, with a summary derived from visible, authorized dashboard blocks; preserve custom saved block order.

### Added
- Local dashboard preview using the real React shell and components with isolated synthetic data, role selection and dark-mode control (`npm run preview:dashboard`).

## [35.121.6] - 2026-10-03

### Changed
- Remove the project selector from new and edit feedback forms; new feedback is always submitted for Rondo Club.

## [35.121.5] - 2026-10-03

### Fixed
- Allow feedback authors and administrators to add or replace a private screenshot when editing an existing feedback item, using the same upload field as new feedback.
- Display upload errors in the edit form and refresh the screenshot preview after replacement.

## [35.121.4] - 2026-10-03

### Fixed
- Preserve accented characters, quotes and backslashes in imported Twelve report data.

## [35.121.2] - 2026-10-02

### Changed
- Make feedback URL context a clickable link that opens in a new tab.

## [35.121.1] - 2026-10-02

### Changed
- Sort the feedback overview by descending ID by default, with the newest feedback first and the active sort direction shown in the ID header.

## [35.121.0] - 2026-10-02

### Added
- Show products, quantities and gross amounts for the selected daily revenue report, with on-demand loading and an explicit no-sale note.

## [35.120.1] - 2026-10-02

### Fixed
- Show the playing day alongside senior team names in the Kaderlijst so Saturday and Sunday teams can be distinguished.

## [35.120.0] - 2026-10-02

### Added
- Attach an optional private PNG, JPG or WebP screenshot when submitting feedback, viewable by the submitter and users with feedback access.

### Fixed
- Sort feedback IDs numerically and load all feedback pages so older issues are included in sorting and filtering.
- Refresh feedback lists after status changes and when returning to the overview, including changes made outside the current browser.

## [35.119.3] - 2026-10-02

### Fixed
- Keep the payment-method heading readable in dark mode and describe missing imported data accurately.
- Preserve payment-method revenue and no-sale categories when Twelve reports include canteen staff consumption, coin adjustments, or card-brand details.

## [35.119.2] - 2026-10-02

### Fixed
- Run the daily Twelve revenue import at 07:00 Dutch time so reports arriving after 06:15 are available.

## [35.119.1] - 2026-10-02

### Fixed
- Prevent the invoice form and other rich text fields from crashing when React defers mounting the editor.

## [35.119.0] - 2026-10-02

### Added
- Notify the configured VOG mailbox once when a submission needs coordinator review, with bounded delivery retries and no private document attachments.
- Show an “Upload je VOG hier” bar for linked members with a Justis request date, hidden while their submission is being processed or reviewed.

## [35.118.2] - 2026-10-01

### Fixed
- Restore sender identity in the newsletter inbox preview, show the reply-to address while editing, and visibly distinguish the selected preview device.

## [35.118.1] - 2026-10-01

### Fixed
- Show newsletter previews for configured signing profiles while the Laposta API connection is still being set up.

## [35.118.0] - 2026-10-01

### Added
- Newsletter editor in Communication Planning with one shared template, signing profiles per responsible user, explicit Laposta audience selection and desktop/mobile previews.
- Reviewed draft exports to Laposta with readback verification, duplicate prevention, recovery after interrupted exports and protection against overwriting external edits or scheduled campaigns.
- Administrator settings for encrypted Laposta credentials, the newsletter channel, template and signing profiles.

## [35.117.0] - 2026-10-01

### Added
- Shared entrance accounts with the dedicated Rondo Entree role, no linked member, a scanner-only interface, automatic login redirect and a server-side allowlist for match selection, pass verification, admission scans and match totals.

## [35.116.0] - 2026-10-01

### Added
- Omzetontwikkeling tab with a date range, daily or monthly revenue chart and accessible source figures, excluding no-sale.

### Fixed
- Expand day payment details directly below their source row and explain reports without payment-method details.

## [35.115.0] - 2026-10-01

### Added
- Daily Twelve import through WordPress cron at 06:15 club time, with encrypted AgentMail credentials, shared CLI import logic, overlap protection and a read-only last-run status option.

## [35.114.0] - 2026-09-30

### Added
- Kassaomzet page with monthly revenue, products, VAT, daily payment methods and businessclub billing history.
- Independently assignable `kassaomzet` capability, granted to Bestuur by default. Invoice actions also require financial write access.
- Businessclub invoices reserve original report rows and consume them only after successful sending; draft deletion releases rows and later imports remain available for the next invoice.

## [35.113.1] - 2026-09-30

### Changed
- Replace Gmail OAuth with encrypted AgentMail API key and inbox configuration.

### Fixed
- Catch up on missed reports across all inbox pages, parse negative financial amounts, keep report PDFs out of public uploads, and allow retries after PDF storage failures.

## [35.113.0] - 2026-09-30

### Added
- Import the daily Twelve revenue report (PDF emailed by Twelve) into Rondo: `wp rondo twelve import` scans all received reports via the AgentMail API, parses the PDF and stores the figures as `rondo_twelve_report` posts, with the original PDF kept in protected post metadata for re-parsing.
- REST endpoints under `rondo/v1/twelve/` (behind `financieel_read`) for reports, day/month summaries, per-category and per-product turnover, VAT overview and businessclub days.
- `wp rondo twelve businessclub-invoice --month=JJJJ-MM` creates a draft invoice for one month of businessclub turnover, with one net line per day plus a 9% VAT line. Credentials are stored encrypted via `wp rondo twelve auth` and never live in the repo.

## [35.112.0] - 2026-09-30

### Added
- Select and transfer planned or completed volunteer tasks from a person's profile, with recipient selection and a confirmation preview. Membership administrators are limited to recorded family relations; board members and administrators can transfer outside the family.
- Preserve registration and attendance history, prevent conflicting or stale transfers, and record an audit trail for each transferred task.

## [35.111.0] - 2026-09-29

### Added
- Filter parents by their children's current player team, including combined filters and CSV export.
- Show each child's current player teams as links on the parent's relationship card, respecting person and team access.

## [35.110.0] - 2026-09-29

### Added
- Filter people by whether they have a Rondo account, combined with existing filters and CSV export; recognize legacy account links and ignore deleted accounts.

## [35.109.0] - 2026-09-28

### Added
- Personal birthday period in dashboard settings, from 1 to 30 days including today, defaulting to 3 days.

### Fixed
- Show membership anniversaries on role dashboards for users with the existing jubilarissen permission, while preserving person access controls.

## [35.108.0] - 2026-09-27

### Added
- Add read-only MCP tools for current team players and their volunteer shift registrations, with team/person access controls, season and past/upcoming filters, and explicit signup versus assigned-duty status.

## [35.107.1] - 2026-09-27

### Fixed
- Stop sending password-reset completion notifications to site administrators while preserving password-reset emails to users.

## [35.107.0] - 2026-09-27

### Added
- Add Bestuur → Sportparkkalender for board members and administrators, with an editable year calendar of inclusive, whole-day closure periods.
- Require an explicit, refreshed choice to keep or cancel existing shifts when saving a closure; preserve assignments, cancellation credit, audit history and the existing notification workflow.

### Changed
- Skip closed dates during every shift-template expansion, including cron, template saves and manual rollout. Manual activities remain available.

## [35.106.0] - 2026-09-27

### Added
- Email volunteers when a coordinator removes their shift signup, with the task, date and time. Show delivery failures or missing contact addresses to the coordinator and record the latest send result.

## [35.105.0] - 2026-09-27

### Changed
- Show communication planning as a Kanban board with Concept, In voorbereiding, Klaar and Afgerond columns, compact cards and channel completion indicators.
- Default to the next two calendar months plus overdue and undated items; show the last 30 days of completed work, with full history available through Alle berichten.
- Collapse planning filters behind one compact toolbar button and show one status at a time on mobile.

### Added
- Drag open communication items between statuses, preserving validation, version checks and channel-based completion.

## [35.104.0] - 2026-09-27

### Added
- Communication overview with permission-aware links to Planning, Club TV and App access.

### Changed
- Move communication planning to `/communicatie/planning` and label it Planning.
- Place Communicatie below Financiën and group Planning, Club TV and App access beneath it.

## [35.103.1] - 2026-09-26

### Fixed
- Show compact birthday and anniversary previews side by side on the board dashboard, with access to all entries.
- Include both native compact and legacy ISO certificate dates in expired and upcoming VOG filters.
- Match dashboard VOG counts to the VOG overview by honoring role and committee exemptions.

## [35.103.0] - 2026-09-26

### Added
- Bestuur-only App access page for setting up the shared Laposta account in an authenticator app.
- Administrator-only configuration with encrypted storage, on-demand QR display, strict URI validation and uncached credential responses.

## [35.102.0] - 2026-09-26

### Added
- Club-configurable communication channels, with stable IDs, editable names and archiving that preserves existing items.
- Multiple channels per communication item, independent completion checkboxes and dates, and automatic completion only after every channel is done.
- Typed WordPress and MCP abilities to list, read, create and update communication items and recurring series, record channel completion and add club channels with administrator permission.

### Fixed
- Preserve recurring occurrence keys when editing items, preventing duplicate monthly items.
- Keep communication search text clear of the magnifying-glass icon by using the shared leading-icon input spacing.

## [35.101.0] - 2026-09-26

### Added
- Shared communication planning for board members, with WhatsApp, newsletter and website channels, ownership, Google Docs links, protected image attachments and internal comments.
- Separate open and sent overviews with search, filters, overdue indicators, manual completion, reopening, cancellation and duplication.
- Monthly and yearly communication series with independent occurrences, audit history, skip, pause and resume controls.
- Dedicated `communicatie` capability, granted to board members and administrators and available in the role capability matrix.

## [35.100.2] - 2026-09-23

### Fixed
- Board dashboard membership totals, season inflow and outflow now count only playing association members and explicitly name that scope. Outflow is labelled incomplete when departed association members have no recorded playing activity.

## [35.100.1] - 2026-09-23

### Fixed
- Link feedback submitters to their accessible person profile from “Submitted by”.

## [35.100.0] - 2026-09-23

### Added
- Board dashboard with birthdays, upcoming membership anniversaries, season membership changes, upcoming volunteer shortages, VOG attention counts and personal tasks.
- Board, coordinator and match-secretary responsibilities combine in one customizable dashboard, with each block retaining its existing permissions.

### Fixed
- VOG dashboard counts now respect person visibility and canonical dates.
- Membership anniversaries accept native compact dates and include the final day of their window.
- Board members retain their coordinator dashboard blocks when holding both roles.

## [35.99.0] - 2026-09-23

### Added
- Personal dashboard for year-group coordinators and match secretaries, combining roles without duplicate fixtures or a role switch.
- Scoped birthdays, assigned teams and player counts, today's training, own tasks, and a seven-day match programme with cancellations, pitch, dressing rooms and freshness information.
- Per-user block visibility and ordering, with server-side role checks on every data and preference request.

### Changed
- Existing match-secretary roles gain dashboard programme access without additional person, team-record or finance permissions.
- Existing operational dashboard tools remain available through “Overige overzichten”. Birthdays remain a dashboard block without a separate navigation item.

### Fixed
- Dashboard birthday and task-person summaries respect record visibility, and overdue tasks are sorted before limiting the displayed list.

## [35.98.0] - 2026-09-22

### Added
- Shared tournament payment overview for tournament coordinators and finance readers, with tournament, team and payment-status filters, filtered totals, invoice numbers, payment dates and payment methods.
- Read-only tournament payments endpoint using existing invoice payment states without granting tournament management or general invoice access.

## [35.97.0] - 2026-09-22

### Added
- Invite additional teams to an open published tournament without changing existing registrations or payments.
- Invite current team staff without a Rondo account, with account creation instructions and access to their existing invitation after normal account activation.

### Changed
- Select tournament staff by person, show missing accounts and email addresses, and preserve invitation receipts across account creation.
- Retry failed invitations without resending successful invitations; include invited staff without accounts in tournament communication and payment emails.

## [35.96.4] - 2026-09-22

### Changed
- Rename the personal tournament menu, page title, back link and email action to Toernooien.

## [35.96.3] - 2026-09-22

### Changed
- Always show Mijn toernooien to signed-in users, including those without tournament assignments.
- Show guidance and current tournament coordinator names, email addresses and phone numbers when the personal tournament list is empty.

## [35.96.2] - 2026-09-22

### Fixed
- Bestaande koppelingen naar gearchiveerde teams blokkeren het opslaan van andere wijzigingen in het trainingsschema niet meer. Nieuwe koppelingen naar inactieve teams blijven geweigerd.
- Toon fouten en overlapmeldingen direct bij de knop ‘Schema opslaan’, met behoud van niet-opgeslagen wijzigingen.

## [35.96.1] - 2026-09-21

### Changed
- De tweewekelijkse vrijwilligersmail licht onder de inschrijfknop toe dat leden kunnen worden ingedeeld als zij niet aan het vrijwilligersbeleid voldoen, met een link naar het beleid en uitleg over de toewijzingsmail, ruilen en vervanging.

## [35.96.0] - 2026-09-21

### Added
- Privé-overzicht “Nog in te delen” voor vrijwilligersbeheerders en bestuur: filter op afgeronde en ingeplande diensten, toon gezinsverplichtingen één keer en wijs direct passende diensten toe met de bestaande toewijzingsmail.

## [35.95.1] - 2026-09-21

### Changed
- De tweewekelijkse vrijwilligersmail toont beschikbare diensten voor de drie eerstvolgende weekenden, met behoud van zondag 19:00 als verzendmoment.

## [35.95.0] - 2026-09-19

### Added
- Bestuursleden kunnen ruimtes ook buiten openingstijden reserveren, wijzigen en verlengen. De server controleert de actuele bestuursrol van de handelende gebruiker; overige reserveringsregels en conflictdetectie blijven gelden (feedback #10641).

## [35.94.0] - 2026-09-19

### Added
- Bestuursleden kunnen ruimtes reserveren namens Bestuur, op basis van de bestuursrol van de reserveringshouder en zonder een aparte commissie aan te maken (feedback #10642).

## [35.93.0] - 2026-09-19

### Added
- Ingeschreven vrijwilligers krijgen automatisch een wijzigingsmail met de oude en nieuwe datum, tijden, soort taak en toelichting bij aanpassing van een toekomstige inschrijftaak. Mislukte verzendingen worden opnieuw geprobeerd; geannuleerde of inmiddels opnieuw gewijzigde taken sturen geen verouderde melding (feedback #10633).

## [35.92.0] - 2026-09-19

### Added
- Links to published task instructions in volunteer reminder emails, automatically matched to the task type.
- Playing-day labels beside teams in volunteer statistics to distinguish Saturday and Sunday teams.

### Fixed
- Sort team names naturally by age group and team number in ascending and descending order.

## [35.91.0] - 2026-09-19

### Added
- Typed MCP actions to create feedback and update its workflow through the existing domain API, including notification delivery evidence, administrator-only workflow changes and validation before writes.

## [35.90.0] - 2026-09-19

### Added
- Add “Dienst toewijzen” alongside regular coordinator signups, with a configurable task-type email and calendar attachment explaining responsibility, replacements and swaps.
- Prevent members from cancelling explicitly assigned duties, including during the signup grace period, while keeping coordinator removal available and preserving existing signup rules.

## [35.89.0] - 2026-09-19

### Added
- Read-only feedback discovery through the WordPress Abilities API and AI Connector MCP, with workflow status filters, pagination and the existing feedback overview permissions. Defaults to open items and includes triage details without author email addresses.

## [35.88.3] - 2026-09-18

### Changed
- Send volunteer recruitment emails every other Sunday at 19:00, starting 20 September 2026. Skip alternate Sundays even after an empty or missed round, and replace any previously scheduled off-week event.

## [35.88.2] - 2026-09-18

### Fixed
- Prevent volunteer weekend mail hook arguments from crashing WordPress startup and scheduled callbacks, restoring API access, navigation data, and reverse sync.

## [35.88.1] - 2026-09-18

### Fixed
- Allow sponsor contacts without personal names to activate accounts using their company name, with valid unique usernames and company display names.

## [35.88.0] - 2026-09-18

### Added
- Sunday evening volunteer emails for open Saturday and Sunday shifts two weeks later, personalized to outstanding player and family duties and current certificate/pool eligibility. Addresses are deduplicated, checked again before sending, and processed in batches of at most 25 per minute.

## [35.87.1] - 2026-09-18

### Changed
- Use the configured club logo in the shared email header, sized to at most 64 pixels high and 160 pixels wide, place the email heading beside it, and remove the decorative accent stripe.

- Apply the configured club accent to email buttons and links and the configured background color to the shared email shell.

- Apply club branding to payment and VOG links, feedback callouts, mentions and digest sections, and wrap tournament assignment emails in the shared template.

## [35.87.0] - 2026-09-18

### Added
- Season-based Inschrijftaken filters and optional planned, completed, required, and status columns on Relaties, including shared family duties and CSV export; restricted to the Bestuur and Vrijwilligers roles in both the UI and API.

## [35.86.1] - 2026-09-18

### Changed
- Move the volunteer team overview into a separate Per team statistics tab, hide teams without people, and preserve the selected tab when changing season.

## [35.86.0] - 2026-09-18

### Added
- Team overview in volunteer statistics for board members and volunteer managers, showing current members and linked parents, unique Rondo accounts, required duties after exemptions, and registered duties. Family duties may count for each child.

## [35.85.0] - 2026-09-16

### Added
- Explicit full-team access capability, assignable independently from general staff roles. Board members and administrators retain full access; coordinators retain assigned teams and personal Mijn team access.

### Fixed
- Hide and protect Teams for general staff without explicit team access, including direct URLs, search, and record reads.
- Show coordinators the complete club-wide Kaderlijst with limited team labels and contact fields, linking only to accessible team details.

## [35.84.2] - 2026-09-16

### Fixed
- Grant roles from current committee memberships immediately when an account is created, including through self-service activation, using the same role reconciliation as subsequent synchronization.

## [35.84.1] - 2026-09-16

### Changed
- Open Relaties as the start page for scoped year-group coordinators and remove Dashboard from their navigation.

## [35.84.0] - 2026-09-16

### Added
- Separate role capabilities for Commissies, Jubilarissen, and the Feedback overview, with server-side checks and matching navigation. Feedback submission and access to the submitter's own thread remain available to all signed-in users.

### Fixed
- Limit coordinator team lists, detail pages, search results, and record lookups to assigned year-group teams and personal Mijn team teams.
- Exclude restricted section data from dashboard cards and cached summaries.

## [35.83.0] - 2026-09-16

### Added
- Configure teams alongside age groups for coordinator roles. Current players of those teams, including dispensation players, share the same read scope across member lists, search, profiles, exports and record abilities.

### Fixed
- Respect assignment dates when assigning Sportlink roles and creating accounts. Reconcile scoped coordinator roles on linked accounts hourly so they can start or expire without a new Sportlink payload, while preserving manual overrides.
- Remove stored person-access selections when deleting a custom role so recreating its name cannot restore old grants.

## [35.82.3] - 2026-09-14

### Fixed
- Include KNVB playing time, halftime and pupil time-outs in team calendar end times, with age and division exceptions. O17 matches now reserve 95 minutes; existing subscriptions keep their event IDs and receive updated revisions.

## [35.82.2] - 2026-09-14

### Fixed
- Show one coherent member VOG status after submission, preserving prior validity without conflicting missing-VOG instructions. Keep replacement uploads collapsed during review and show the upload form when a new document is required.

## [35.82.1] - 2026-09-14

### Fixed
- Recognize active Verenigingsscheidsrechter assignments in the default roles exempt from volunteer duties.

## [35.82.0] - 2026-09-14

### Added
- Compare VOG identity fields with member details and let coordinators record an explicit identity check, optionally retaining verified legal names for future VOGs without changing member display names.
- Add member-visible inquiries that keep submissions open, with clearer pending messages and approval receipts.

### Changed
- Simplify VOG settings to organization names with volunteer function and code 84 defaults. Automatically enforce organization, selected screening codes and issue date on digital approvals.
- Recalculate review checks against current settings and identity; reject stale review decisions and stop using saved names when profile identity changes.

## [35.81.0] - 2026-09-14

### Added
- Add an explicit, permission-checked person choice for FreeScout activities when a customer email matches several people or the conversation customer changes.

### Fixed
- Preserve the original person, content and visibility of existing FreeScout activities during customer changes and repeated delivery. Unresolved new activities wait in the FreeScout queue instead of WordPress moderation.

## [35.80.2] - 2026-09-14

### Fixed
- Allow Rondo members with a linked profile to identify for the basic FreeScout sidebar through an existing active FreeScout account, independently of administrative mailbox permissions.
- Expose basic sidebar eligibility separately from managed mailbox access while preserving person visibility, financial restrictions, and verified-email requirements.

## [35.80.1] - 2026-09-14

### Fixed
- Simplify VOG PDF selection to one PDF, without a redundant file count, numbering or reorder buttons. Keep ordering controls for multiple scan photos.
- Identify GAAV validation requests as RondoClub to avoid the HTTP 403 returned for WordPress's default user agent.

## [35.80.0] - 2026-09-13

### Added
- Add provisional KNVB Oost 2026/27 matchdays, cup rounds, catch-up dates and Friday tournaments to team calendar subscriptions when no match is scheduled.
- Select the calendar by Sportlink competition and matchday, and withdraw provisional entries when a real fixture is published.

## [35.79.0] - 2026-09-13

### Added
- Show Sportlink parent field numbers for existing imported relationships using complete, dated source observations.
- Preserve pending or failed parent writes and newer confirmations when importing field numbers.

### Changed
- Give confirmed parent field labels a subtle light gray background.

## [35.78.0] - 2026-09-13

### Added
- Football landing page tiles linking to the accessible football pages, using the same order and permissions as the sidebar.

### Fixed
- Allow active sidebar sections to be collapsed and preserve the choice across navigation and reloads.

## [35.77.1] - 2026-09-13

### Changed
- Display confirmed Sportlink parent field labels as muted text without a colored badge background.

## [35.77.0] - 2026-09-13

### Added
- Record successfully saved profile photos in the member change log with their source: Rondo or Sportlink/voetbal.nl.
- Show photo delivery status separately from its original source, including photos later replaced in Rondo.

### Fixed
- Exclude protected, skipped Sportlink photo imports from the member change log.

## [35.76.1] - 2026-09-13

### Fixed
- Track self-service parent contact changes through each linked child's Sportlink parent slot, including parents without their own KNVB ID.
- Keep parent-slot completion separate from a parent's own membership synchronization and capture the effective parent phone change.

## [35.76.0] - 2026-09-13

### Added
- Editable onboarding draft blocks and full branded previews for member, volunteer and combined welcome emails, including age, recipient-account, VOG and clothing scenarios.
- Preserve existing manual templates as a comparison source; draft saves and previews never enable or send onboarding mail.

## [35.75.0] - 2026-09-13

### Added
- Persistent source inventory and targeted onboarding checks in the regular member import, with conservative baseline handling, explicit completeness checks and retries; automatic email remains disabled.

### Fixed
- Keep pending source checks visible as onboarding blockers, even when an older observation was complete.

## [35.74.0] - 2026-09-12

### Added
- Empty Voetbal landing page with a collapsible menu for Teams, Kaderlijst, Trainingsschema, Toernooien, Toegangsstatistieken and Tuchtzaken.

### Changed
- Move Commissies between Relaties and Sponsoren, and Jubilarissen under Vrijwilligers while preserving existing page permissions.
- Keep accessible submenu items standalone when their parent is hidden by permissions.

## [35.73.3] - 2026-09-12

### Changed
- Move team calendar subscriptions from Mijn gegevens to the selected team on Mijn team.

## [35.73.2] - 2026-09-12

### Fixed
- Keep the onboarding simulation notice and result count readable in dark mode, and use singular wording for one result.

## [35.73.1] - 2026-09-12

### Fixed
- Match training times on Mijn team to the roster cards with rounded corners, a subtle border, and a plain heading.

## [35.73.0] - 2026-09-12

### Added
- Administrator-only onboarding simulation in the existing email settings, showing recipient selection, source coverage, planning blockers and mail-block decisions without sending email.
- Native private onboarding rounds, an authenticated observation contract and durable per-recipient delivery reservations for subsequent automation work. First observations are treated as baseline; no scheduler or automatic sends are enabled.

### Fixed
- Explicit role start and end dates take precedence over stale current-role flags when selecting volunteers and VOG requirements.

## [35.72.0] - 2026-09-12

### Added
- Dedicated `manage_training` capability, assignable through the role capability matrix and granted to administrators, for managing training schedules and settings.

### Removed
- Training feature flag: schedules and team training times are available without a toggle, while management follows the dedicated capability and API reads remain public.

## [35.71.1] - 2026-09-12

### Changed
- Make all training schedule read endpoints public regardless of the feature flag, including direct browser access without a REST nonce. Settings and write operations remain restricted to administrators and follow the flag.


## [35.71.0] - 2026-09-12

### Added
- Eighth and three-quarter pitch allocations in training settings, block editing, dragging, and the API, preserving existing quarter-based values.
- Configurable age-group colors across all training versions, including color groups for standalone keeper sessions and derived colors in API responses.

### Fixed
- Readable training settings and day headings in dark mode, with contrasting text on colored blocks.


## [35.70.2] - 2026-09-12

### Changed

- Place Trainingsschema under Teams alongside Kaderlijst in the sidebar.

## [35.70.1] - 2026-09-12

### Fixed

- Keep Kaderlijst grouped under Teams when the training planner is visible, and display the training page title in the app header.

## [35.70.0] - 2026-09-12

### Added

- Plan weekly training blocks by dragging teams or standalone sessions across named pitches and quarter/half/full pitch allocations, with configurable age-group defaults and per-team overrides.
- Create and copy independent schedule versions such as regular and bad-weather schedules, select an active version for Team and Mijn team, and retrieve every saved version through the API using a stable identifier.
- Gate the complete training feature and API behind an admin-only feature toggle by default, with server-side overlap checks, stale-write protection, and recoverable deletion of inactive schedules.

## [35.69.2] - 2026-09-12

### Changed

- Add a WhatsApp button beside visible mobile numbers in Mijn team for staff, players, and parents, preserving existing contact permissions and supporting international mobile numbers.

## [35.69.1] - 2026-09-12

### Fixed

- Show the other parent or guardian's existing profile photo in Mijn gegevens while keeping photo editing and photo sync status restricted to the user's own profile and minor children.

## [35.69.0] - 2026-09-12

### Added

- Include the current playing teams of linked minor children in Mijn team, with player names and photos for parents. Player and parent contact details still require the viewer's own current coaching role in that team.
- Show each team's current staff with photos, roles, and expandable contact details for everyone who can view that team, including players and parents.

## [35.68.0] - 2026-09-12

### Added

- Give players access to Mijn team with teammate names and photos. Contact details and parent information remain available only in teams where the current user also has an active coaching or team-management role, enforced in the server response and interface.

## [35.67.0] - 2026-09-12

### Added

- Show player photos in Mijn team, with initials when a photo is missing or cannot load, using thumbnails scoped to the coach's current players.

### Changed

- Redesign Mijn team as a compact player list with expandable player and parent/guardian contact details, and use the existing profile tabs to switch between teams.

## [35.66.0] - 2026-09-12

### Added

- Let members upload and crop their own profile photo and those of their minor children from Mijn gegevens, using household-scoped permissions and the existing Sportlink photo queue.

### Changed

- Simplify Mijn gegevens with a family member selector, prominent profile photo, and collapsible membership, wallet and team calendar sections; keep contact details and the selected person's contribution status visible.

## [35.65.3] - 2026-09-12

### Changed

- Enlarge the profile photo to 112 pixels, show the company name after the person's name and place role badges beside demographic details with responsive wrapping.

## [35.65.2] - 2026-09-12

### Changed

- Display role history as compact text rows with aligned role, team or committee, and period columns; remove decorative role images.
- Give Roles and Timeline the full content width without the task/account sidebar or its mobile task button, using the same plain cards as the profile.
- Move vCard export beside the external service links in the person header, remove the redundant Back button and hide the More actions menu when no actions remain.

## [35.65.1] - 2026-09-12

### Changed

- Compact person contact rows and use an icon-only contact edit control matching the address pencil.
- Keep the bondsnummer visible above the Sportlink disclosure and omit the season from the shift summary.

### Fixed

- Balance the spacing above and below the divider between VOG and IVA documents.

## [35.65.0] - 2026-09-12

### Changed

- Simplify the person header with a plain name, smaller photo and consistent role badges; retain distinct financial and membership warnings.
- Place a subtle icon-only edit action at the top right and group Sportlink refresh, vCard export and administrator-only merging under More actions.
- Move person type into collapsed management settings in the person editor. Preserve edit permissions and submit only changed identity fields.

## [35.64.1] - 2026-09-12

### Changed

- Use an icon-only VOG edit control with the same pencil size and gray styling as address editing, retaining its accessible label and expanded state.

## [35.64.0] - 2026-09-12

### Changed

- Simplify person profiles with three columns on wide screens, two on tablets and one on mobile. Merge addresses into contact details, move relations left, and group membership and documents in the middle.
- Combine VOG and attached IVA certificates in one Documents card with shared status badges labelled “Geldig”; show VOG date controls only after choosing to edit.
- Summarize shift obligations and the next signup, with family breakdown and nonempty history behind Details. Show completed progress using the existing family-aware attribution calculator.
- Collapse Sportlink details and account administration, compact empty tasks, and remove decorative stripes and gradient card titles on the Profile tab.

## [35.63.0] - 2026-09-12

### Added

- Show an IVA / Sociale Hygiëne card below Sportlink on person profiles only when a certificate is attached, with approval status, completion date and protected certificate access.

### Changed

- Replace profile photo sync text and the seasonal upload notice with a small green check or amber waiting icon on the photo. Hide the icon for unlinked profiles and keep the detailed status accessible on the icon.

## [35.62.0] - 2026-09-12

### Added

- Automatically queue manually uploaded profile photos for Sportlink, with visible pending, sending and confirmed status and an inclusive 1 July through 31 October window in Europe/Amsterdam.
- Administrator-only, revision-bound photo export, claim and confirmation endpoints plus a paginated pending queue for the existing five-minute reverse sync.

### Fixed

- Protect manually uploaded Rondo photos from stale Sportlink imports and stop automatic retries after an uncertain photo upload.

## [35.61.0] - 2026-09-12

### Added

- Crop profile photos before saving with a square preview, dragging, two-finger pinch zoom, a zoom slider, keyboard positioning, reset and cancellation. Saving exports a JPEG up to 800 × 800 pixels without enlarging small crops.

### Fixed

- Make the profile photo edit control accessible by keyboard and refresh the person photo after saving.

## [35.60.4] - 2026-09-12

### Fixed

- Preserve sponsor-company contacts, Sponsit source IDs and pass settings when merging people, include sponsor links in the preview, and block conflicting sponsor identities or primary passes before making changes.

## [35.60.3] - 2026-09-11

### Fixed

- Respect future invoice send dates when sending manually or in bulk: scheduled invoices remain queued until their date, and sending early requires explicitly cancelling the schedule first.

## [35.60.2] - 2026-09-11

### Fixed

- Replace the unstyled VOG file input with a visible Dutch file-picker button and upload icon, separating file limits from the action and showing the selection count.

## [35.60.1] - 2026-09-11

### Fixed

- Clear stale VOG file selections after invalid replacements or source changes, preventing accidental submission of a previously selected document.

## [35.60.0] - 2026-09-11

### Added

- Guided VOG uploads from the member profile, including original PDFs, scan PDFs, and ordered JPG/PNG pages with previews and clear instructions for incorrect uploads.
- Official Justid GAAV validation of unchanged digital originals, conservative identity and screening-rule matching, and a coordinator review queue with explicit paper-original checks.
- Private temporary document storage, access checks, bounded retries, expiring submissions, and administrator-configured automatic approval rules that remain disabled until configured.

### Changed

- Approved VOG submissions update the existing VOG date and modification timestamp for Sportlink reverse sync; pending or rejected uploads preserve the previous valid registration.

## [35.59.8] - 2026-09-09

### Fixed

- Match the password generation button to club branding with a full-width secondary style, rounded corners and a visible keyboard focus outline.

## [35.59.7] - 2026-09-09

### Changed

- Name Rondo on the single-person activation confirmation and explain that password setup comes next, replacing irrelevant guidance about activating another account.

## [35.59.6] - 2026-09-09

### Changed

- Introduce Rondo and its account benefits in activation emails, remove the redundant Account label, and explain the activation steps before the button with validity and unsolicited-request guidance below it.

## [35.59.5] - 2026-09-08

### Changed

- Show the submitted email address on the activation confirmation screen, with an option to use another address and a direct membership administration contact link, while preserving the same response for known and unknown addresses.

## [35.59.4] - 2026-09-08

### Changed

- Clarify account activation with an illustrated list of account benefits, club-branded newsletter email guidance and an explanation of parent accounts.

## [35.59.3] - 2026-09-07

### Fixed

- Keep explicitly inactive roles without an end date in team history while excluding them from current rosters, counts, fee matching, staff lists and role eligibility.

## [35.59.2] - 2026-09-07

### Fixed

- Style the native app consent screen with the connected club’s logo, Rondo branding, compact permission text and accessible mobile buttons.

## [35.59.1] - 2026-09-07

### Fixed

- Repair mobile account activation with a full-width submit button, compact header, readable spacing and selectable identity cards; show the parent name field only when a parent/guardian identity is selected.
- Skip the identity picker when only one person without a parent/guardian option can activate; show their name and the account creation button directly.

## [35.59.0] - 2026-09-07

### Added

- Personal My Team contact rosters for current trainers, coaches, and team managers, including their players and parents/guardians, with a team selector for multiple assignments (scoped implementation of feedback #11647).
- A contact-only endpoint that exposes no account registration or volunteer-task information and does not grant access to general person records. Team rosters are excluded from offline API caching.

## [35.58.0] - 2026-09-07

### Added

- Select multiple age groups in the People filter to combine them into one list, including pagination and CSV export (feedback #10328).

## [35.57.1] - 2026-09-07

### Fixed

- Recalculate invoice due dates from the scheduled send date and configured payment term when creating or rescheduling a draft, including bulk scheduling and the draft editor.
- Clear outdated draft PDFs when rescheduling an invoice.

## [35.57.0] - 2026-09-07

### Added

- Current teams and shareable calendar subscription links on each person's My Details card.

### Fixed

- Calendar subscription buttons now open visible instructions and a copyable URL for Google Calendar, Outlook, and device calendar apps, including browsers without a webcal handler.

## [35.56.1] - 2026-09-07

### Fixed

- Match local team names containing WordPress smart apostrophes to their Sportlink programme and calendar.

## [35.56.0] - 2026-09-07

### Added

- Team match overview covering the current season, including home and away fixtures, results, cancellations, and upcoming/past filters.
- Stable ICS subscription links per team with rescheduling updates, cancellation tracking, and cached data during Sportlink outages.

## [35.55.5] - 2026-09-07

### Changed

- Remove the Kaderlijst group column so the roster starts with Team, while retaining the age-group and year filters.

## [35.55.4] - 2026-09-07

### Changed

- Combine Kaderlijst age group and year into one compact Groep column while retaining separate age-group and year filters.

## [35.55.3] - 2026-09-07

### Changed

- Keep the Kaderlijst name column at a compact 180px target width, wrapping long names and leaving spare space after the contact details.

### Added

- Add a WhatsApp shortcut beside each Kaderlijst phone number, alongside the existing telephone and email links.

## [35.55.2] - 2026-09-07

### Changed

- Make the Kaderlijst easier to scan with a compact age-group column, a combined full-name column, and clear separators between teams.

### Fixed

- Keep Kaderlijst group labels and team separators aligned with the visible rows after filtering or sorting.

## [35.55.1] - 2026-09-07

### Fixed

- Valid native pilot sessions now work alongside Novamira OAuth without granting global WordPress authentication or bypassing other route and token checks.
- Missing Authorization headers no longer trigger a PHP deprecation warning in the mobile gateway.

## [35.55.0] - 2026-09-06

### Added

- The native pilot includes the dedicated synthetic demo club, with a pinned HTTPS login callback and separately enabled read-only review-account gateway.

## [35.54.0] - 2026-09-06

### Added

- Separately prepared AWC pilot builds with verified HTTPS callbacks, a fixed club directory, read-only member screens and Wallet export.
- Opt-in pilot adapter with pinned tester account/person pairs, a pilot deadline, seven-day device sessions, isolated credentials, policy revocation and token/Wallet rate limits.
- Reusable authorization runtime and pilot regression tests; the original experiment remains blocked on production.

## [35.53.1] - 2026-09-06

### Fixed

- Place the native Wallet button above the membership pass so it is visible without scrolling.

## [35.53.0] - 2026-09-06

### Added

- Development-only direct membership-pass export to Apple Wallet and Google Wallet from the native app, reusing the club's existing generators, pass choices and personal-household access rules.
- In-memory Apple PassKit presentation and an allowlisted Google save-link handoff, with provider availability, bounded payloads and no automatic request retries.

## [35.52.1] - 2026-09-06

### Fixed

- Space and wrap the mobile household action links independently so profile editing and pass access do not run together.
- Remove the province input from the mobile address form while preserving its existing stored value when saving an address.
- Replace separate country/name inputs with a Dutch country dropdown that derives the ISO country code automatically, including existing English names and three-letter codes.

## [35.52.0] - 2026-09-06

### Added

- Development-only native editing of the member's own phone numbers, verified email addresses and household home address, using the existing profile services and audit trail.
- Separate profile consent without upgrading old device sessions, strict self-only field groups, server-driven read-only states and readback after uncertain write responses.
- Profile contract tests for consent, foreign targets, validation, household address propagation, email verification/cancellation and logout or connection-loss races.

## [35.51.0] - 2026-09-06

### Added

- Development-only native signup/cancellation for the current member's volunteer duties, with explicit browser consent, duty confirmation, overlap confirmation and server-driven cancellation availability.
- Narrow write adapter retaining existing member permissions, certificate/pool requirements, capacity locks, signup windows, cancellation deadlines and email scheduling. Old read-only sessions remain read-only after refresh.
- Tests for scope isolation, own-person writes, capacity, overlap, certificates, pool membership, cancellation deadlines, duplicate submissions, lost responses and logout races.

### Fixed

- Previously handled native launch URLs no longer displace an authenticated session when no login is pending.

## [35.50.1] - 2026-09-06

### Fixed

- Mobile membership passes use the club's server-provided Wallet background instead of a Rondo gradient, sharing color fallbacks and pass-type presentation with the web pass. Sponsor passes retain light styling and businessclub logos; normal passes use the reviewed club logo without a frame or padding.

## [35.50.0] - 2026-09-06

### Added

- Development-only mobile login resumption: pending PKCE state survives process termination in native secure storage for ten minutes, with explicit resume/cancel controls and durable one-time callback consumption.
- Tests for cold callbacks, duplicate delivery, cancellation, expiry, directory changes and storage failures.

### Fixed

- Existing-account Magic Login emails retain the strictly validated mobile authorization destination through Rondo's existing email flow; other login destinations and provider checks remain unchanged.

## [35.49.1] - 2026-09-06

### Changed

- Mobile club logos render without a frame, background or inner padding. Reviewed club-directory entries can select the club's official HTTPS logo, including AWC's specified SVG, independently of the API origin.

## [35.49.0] - 2026-09-06

### Added

- Development-only mobile session restoration with iOS Keychain and Android Keystore storage, rotating refresh tokens with an absolute 30-day expiry, reuse detection, and durable offline logout with queued revocation.
- Session lifecycle tests for concurrent refresh, logout races, vault/network failures, expiry, changed permissions and server revocation.

### Changed

- The compact mobile header uses the website's real wordmark, Figtree headings and brand palette beside the club logo. Native launcher and splash artwork use the Rondo logo.
- Native bridge logging is disabled to keep credentials out of plugin logs. Simulator-only iOS entitlements support the real Keychain with local signing.

## [35.48.0] - 2026-09-06

### Added

- Mobile development screens for Start, personal and household passes with QR detail, a volunteer month calendar, own duties, duty detail, household details, and More with club switching. The calendar counts eligible duties per day and marks existing signups.
- Narrow development-only read adapters for personal passes and member calendars, using the existing REST permissions and signup rules. Actions that write data or add Wallet passes open fixed club pages in the system browser.

### Changed

- Browser and mobile passes share QR rendering; mobile route history and query data are discarded when the app session ends.

## [35.47.1] - 2026-09-06

### Fixed

- The development-only mobile spike preserves its validated local authorization URL after the WordPress login form POST, so a first login can return to the app. Other login redirects remain unchanged.

## [35.47.0] - 2026-09-06

### Added

- Isolated Capacitor 0.1.0 development experiment for club selection, browser login with PKCE, and short read-only sessions. Includes native project scaffolds, a separately installed development-only WordPress adapter, and contract tests; not enabled on production.
## [35.46.2] - 2026-09-06

### Fixed

- De uitnodigingslijst voor toernooien toont alleen teams met actuele spelers; oude teams met uitsluitend kaderleden worden niet meer aangeboden. Bestaande inschrijvingen en hun kadertoewijzing blijven beschikbaar.

## [35.46.1] - 2026-09-06

### Fixed

- De kaderlijst toont dezelfde persoon, hetzelfde team en dezelfde functie één keer wanneer meerdere actuele functiehistoriekregels dezelfde inzet beschrijven.

## [35.46.0] - 2026-09-06

### Added

- De vrijwilligersstatistieken tonen een cumulatieve grafiek van aangemaakte Rondo-accounts over alle seizoenen, inclusief het aantal nieuwe accounts van vandaag.

## [35.45.1] - 2026-09-06

### Fixed

- Nieuwe en gewijzigde adressen gebruiken standaard Nederland en landcode NL; lege landen of landcodes worden niet meer opgeslagen en kunnen de Sportlink reverse sync niet meer blokkeren.

## [35.45.0] - 2026-09-05

### Added

- Toegangsstatistieken in het desktop- en mobiele menu: bekijk live aantallen per pastype en blader terug naar eerdere wedstrijden zonder zelf te scannen.

## [35.44.2] - 2026-09-05

### Fixed

- Oud-leden met een geldig sponsorrecht kunnen hun sponsorpas gebruiken, inclusief Wallet en QR-toegangscontrole; reguliere ledenpassen blijven geblokkeerd bij beëindigd lidmaatschap.

## [Unreleased]

### Added

- Wijzigingen in Rondo-rollen en -rechten kunnen direct een privacy-minimaal, ondertekend FreeScout-event versturen; een duurzame wachtrij met herstartveilige retries en een uurlijkse herstelronde houdt mailboxtoegang actueel.
- De FreeScout-sidebar kiest bij een gedeeld e-mailadres automatisch de unieke persoon met dezelfde afzendernaam, of anders het enige actieve lid.
- Sportlink-overschrijvingsverzoeken in FreeScout kunnen via hun gevalideerde relatiecode direct het juiste Rondo-profiel tonen, zonder de berichtinhoud naar Rondo te sturen.
- De FreeScout-sidebar linkt ouders/verzorgers en actuele teams rechtstreeks naar hun Rondo-pagina, biedt WhatsApp naast mobiele nummers en toont de vrijwilligersplicht plus komende en recente inschrijftaken op **Acties**.
- De FreeScout-sidebar toont voor gebruikers met ledenadministratie- of financiële rechten een directe, persoonsgebonden Sportlink-link wanneer een geldig KNVB-ID beschikbaar is.
- Gebruikers met financiële schrijfrechten kunnen zich ook via Rondo bij FreeScout aanmelden; financiële leesrechten alleen geven geen toegang tot de Contributie-mailbox.
- De Rondo-sidebar ondersteunt een generiek `basis.v1`-beleid voor iedere door de FreeScout-beheerder geselecteerde mailbox; geldige Rondo-identiteit bepaalt de profieltoegang, terwijl financiële gegevens beperkt blijven tot aangewezen mailboxbeleid en financiële rechten.
- De FreeScout-sidebar toont openstaande contributiefacturen uitsluitend aan de exact gekoppelde Rondo-gebruiker met `financieel_read` of `financieel`; de nieuwe Contributie-mailboxmapping vereist `financieel` en bewaart geen factuurgegevens in FreeScout.
- De FreeScout-sidebar toont bij een gedeeld e-mailadres alle toegankelijke Rondo-profielen in een compacte keuzelijst en wisselt binnen hetzelfde iframe tussen hun volledige profielkaarten.
- Gepubliceerde inkomende en verzonden FreeScout-antwoorden verschijnen afzonderlijk en idempotent in de Rondo-tijdlijn, zonder berichttekst; verzonden antwoorden gebruiken de bestaande subjectbinding voor de auteur.
- De Rondo Integration-module kan live, mailboxspecifieke ledeninformatie ophalen via ondertekende FreeScout-services met replaybeveiliging, exacte e-mailmatching, actuele agentrechten en een vast privacy-allowlist voor Ledenadministratie.
- FreeScout-conversaties kunnen idempotent als native Rondo-activiteit worden gemaakt en bij een expliciete klantwijziging veilig worden verplaatst, verborgen of hersteld zonder e-mailadressen op te slaan.
- Beheerders kunnen de bewaartermijn voor de FreeScout integratie-audit instellen op 90 tot 730 dagen; een serverinstelling blijft leidend en vergrendelt het veld.
- Toernooicoördinatoren kunnen na publicatie per team de actuele kaderleden synchroniseren of de opdracht handmatig herverdelen; nieuwe kaderleden krijgen één uitnodiging, verwijderde kaderleden verliezen direct toegang en iedere wijziging wordt gelogd.
- Toernooicoördinatoren kunnen bij publicatie in één keer alle teams met actief Rondo-kader selecteren; de controle toont vooraf hoeveel teams en kaderleden worden uitgenodigd en welke teams worden overgeslagen.
- Toernooi-inschrijvingen kiezen hun contactpersoon met één klik uit het toegewezen Rondo-kader; naam, e-mailadres en mobiel nummer komen uit het gekoppelde persoonsprofiel.
- Toernooicoördinatoren kunnen open en gesloten toernooien wijzigen, inclusief datum en tijd, met versiecontrole, prijsvergrendeling na de eerste inschrijving en een optionele wijzigingsmail naar kaderleden en ingeschreven contactpersonen.
- Rondo kan als beveiligde OpenID Connect-provider voor de eigen FreeScout-integratie werken, met PKCE, ondertekende ID-tokens, een blijvend anoniem subject, exacte e-mailverificatie en beheerbare client- en sleutelrotatie.
- Toernooicoördinatoren krijgen operationele totalen per leeftijdslaag, externe voortgang, CSV- en PDF-export, planner-notities, activiteitengeschiedenis en gecontroleerde programmaverzending naar uitsluitend ingeschreven teams.
- Toernooi-inschrijvingen mailen de betaallink aan het toegewezen kader, versturen configureerbare herinneringen standaard zeven en twee dagen voor de betaaldeadline en bieden de coördinator een handmatige herinneringsactie.
- Toernooicoördinatoren kunnen onbetaalde inschrijvingen veilig heropenen; Rondo trekt de oude betaallink in en maakt na een nieuwe bevestiging een nieuwe factuur.
- Publicatie van een toernooi wordt geblokkeerd totdat een bruikbare standaard Mollie-rekening voor toernooien is gekozen.
- Ingediende toernooi-inschrijvingen krijgen één blijvende Mollie-betaallink; kaderleden kunnen direct betalen en toernooicoördinatoren zien en herstellen de betaalstatus, met een apart instelbare Mollie-rekening voor toernooien.
- Toernooicoördinatoren kunnen concepten en gepubliceerde toernooien verwijderen; gekoppelde inschrijvingen verdwijnen mee en Rondo waarschuwt dat aangemelde teams handmatig geïnformeerd moeten worden.
- De contributie-API levert per lid de actuele Rondo-factuur, het openstaande contributiebedrag en de termijnvoortgang voor veilige synchronisatie met FreeScout.
- Beheerders kunnen onder **Instellingen → Club** kiezen welk team gastpassen gebruikt; actuele spelers en stafleden van dat team kunnen op **Mijn gegevens** twee vaste gastlinks delen en iedere gast bewaart na eenmalige registratie een herbruikbare Apple Wallet-, Google Wallet- of QR-pas.
- Beheerders kunnen onder **Instellingen → VOG** de ledencommunicatie voor ontbrekende, verlopen en bijna verlopende VOG's aanpassen.
- Sponsorprofielen tonen een activiteitenlog van succesvolle logins, logo-aanpassingen en wijzigingen van de Club TV-voorkeur door sponsorcontacten.
- Leden, ouders, sponsoren en Businessclubleden kunnen op **Mijn gegevens** een digitale pas met scanbare QR-code openen als zij geen Apple Wallet of Google Wallet gebruiken.
- Businessclubleden zien op **Mijn gegevens** hun sponsorlogo in een Club TV-voorbeeld en kunnen daar zelf aangeven dat hun bedrijf niet op de narrowcasting mag verschijnen.
- **Betaalstatistieken** splitst contributiefacturen in betaald, in termijnen en openstaand, en toont daarnaast welk percentage van het totale contributiebedrag is geïnd.
- Factuurdetails tonen de volledige betaaldatum en het tijdstip voor directe, handmatige en afgeronde termijnbetalingen; **Betaald op** is ook beschikbaar als optionele kolom in het facturenoverzicht.
- De aparte pagina **Betaalstatistieken** toont ontvangen betalingen, gemiddelde betaaltijd en termijngebruik, filterbaar op factuursoort.
- **Betaalstatistieken** toont een daggrafiek over de laatste 30 dagen en een maandgrafiek over de laatste 12 maanden.
- Het onderwerp van contributiefactuurmails is volledig instelbaar, waarbij het factuurnummer alleen wordt toegevoegd als de bijbehorende variabele in het onderwerp staat.
- Club TV toont bij iedere programma- en uitslagenregel de beschikbare logo's van beide clubs, met de officiële voetbal.nl-logobron als Sportlink zelf geen logo meestuurt; recente uitslagen gebruiken nu dezelfde rustige kaartindeling als wedstrijdinformatie.
- Leden en ouders zien op **Mijn gegevens** per zichtbaar gezinslid de contributiestatus, termijnvoortgang en alleen de betaalactie die op dat moment relevant is.
- Toernooicoördinatoren kunnen toernooien aanmaken, actuele kaderleden per team uitnodigen en de voortgang per Rondo-team volgen.
- Kaderleden kunnen via **Mijn toernooien** één of meer toernooiteams met een spelersaantal per team en één gedeelde contactpersoon inschrijven.
- Alle gebruikers krijgen eenmalig uitleg bij de feedbackknop; bevestiging wordt per account onthouden.
- De nieuwe rol Rondo Kaderlijst geeft toegang tot de volledige kaderlijst zonder de algemene ledenlijst of andere kaderpagina's te openen.

### Changed

- De FreeScout-sidebar toont openstaande contributiefacturen als rustige, volledig klikbare regels met het openstaande bedrag, zonder dubbele randen, herhaalde totaalvelden of vervaldatum.
- De ledenweergave in de FreeScout-sidebar gebruikt kortere labels, zet spelactiviteit direct onder lidsoort en toont WhatsApp als herkenbaar icoon.

- Openstaande contributie toont het open totaal één keer, maakt het factuurnummer zelf klikbaar en zet bedrag, termijninformatie en vervaldatum overzichtelijk onder elkaar; adressen staan op twee regels en **Rondo-account** gebruikt voortaan **Ja**.
- De onduidelijke samenvatting **Digitale pas** is uit de FreeScout-sidebar verwijderd.
- Het tabblad **Proces** in de FreeScout-sidebar heet voortaan **Acties**, zodat duidelijker is dat het onboardingstatussen en open werk bevat.
- De FreeScout-sidebar gebruikt nu het afgesproken compacte kaartontwerp met mailboxlabel, statusbadges en tabbladen voor lid-, contact- en procesinformatie; openstaande contributie blijft als opvallend actieblok zichtbaar.
- API-tokens, integratiewachtwoorden en interne signing-secrets worden centraal met sodium versleuteld opgeslagen; bestaande plaintext-instellingen worden automatisch gemigreerd zonder bestaande versleutelde OAuth- en betaalsleutels onleesbaar te maken.
- Apple Wallet-certificaten en Google Wallet-serviceaccounts worden versleuteld opgeslagen en alleen tijdelijk met bestandsrechten `0600` ontsloten; nieuwe uploads zijn geen publieke WordPress-media meer.
- Mislukte toernooi-betaallinks worden voortaan automatisch met oplopende tussenpozen opnieuw aangemaakt; deelnemers en coördinatoren hoeven geen herstelknop meer te gebruiken.
- Toernooi-PDF's gebruiken het ingestelde clublogo en de clubkleuren uit de financiële instellingen.
- De digitale pas op **Mijn gegevens** gebruikt exact dezelfde ingestelde achtergrondkleur als Apple Wallet en Google Wallet; sponsor- en Businessclubpassen blijven wit.
- Lettermint-soft-bounces worden genegeerd, zodat tijdelijke bezorgproblemen geen opvolgtaak meer aanmaken; hard bounces en spamklachten blijven wel actie vereisen.
- Sponsorinformatie staat op **Mijn gegevens** in een eigen blok onder de contactpersoon, met uitleg over het gebruik van het bedrijfslogo op de tv-schermen bij AWC.
- Het factuurtype **Vrijwilligersboete** en de automatische boetefactuur bij een no-show zijn verwijderd; een no-show blijft wel meetellen voor de vrijwilligersverplichting.
- **Betaalstatistieken** toont de maandinkomsten naast de contributiegrafieken en de dagelijkse inkomsten daaronder over de volle breedte.

### Fixed

- Google Wallet-passen openen weer zonder fout over een ontbrekend seizoen; het ongebruikte seizoensargument is verwijderd.

- Leden met een leeftijdsgroepgebonden stafrol kunnen hun eigen ledenpas en die van minderjarige kinderen weer openen via **Mijn gegevens**.
- Nieuwe tuchtzaakfacturen krijgen de ingestelde administratiekosten weer automatisch als aparte regelpost.
- Foutmeldingen bij bulkacties op facturen tonen voortaan het herkenbare factuurnummer in plaats van het interne WordPress-recordnummer.
- Tijdlijnmomenten bevatten nu expliciet hun UTC-tijdzone en geïmporteerde FreeScout-datums gebruiken de clubtijdzone, zodat relatieve tijden niet verschuiven.
- De publiek vastgelegde Lettermint-token is uit de verificatiedocumentatie verwijderd en de achterhaalde plaintext-optie van de uitgeschakelde Lettermint-plugin wordt bij migratie gewist.
- De eerste FreeScout-aanmelding kan de actuele Rondo-toegang controleren voordat een lokaal FreeScout-gebruikers-ID bestaat; ongeldige niet-lege ID's blijven geweigerd.
- Productiedeploys schakelen automatisch over op een gevalideerde archiefoverdracht wanneer een hostingplatform rsync-schrijfbewerkingen blokkeert.
- OpenID Connect-discovery gebruikt een `/oauth`-issuerpad, zodat een door de host gereserveerde map `.well-known` de metadata niet kan blokkeren.
- Het clublogo in toernooi-PDF's wordt op een vaste kophoogte geschaald, zodat de inhoud direct op de eerste pagina begint.
- De Sportlink-rol `Assistent-trainer/coach` stelt, net als de overige actieve stafrollen, het volledige gezin vrij van verplichte inschrijftaken.
- De lidpasscanner kan passen ook zonder geselecteerde wedstrijd controleren en toont wedstrijdstatistieken voortaan onder de scanresultaten.
- Een datum onderin de mobiele inschrijftakenkalender schuift eerst naar het midden, zodat de details natuurlijk naar beneden openen en de pagina achter het paneel niet meescrollt.
- De mobiele sidebar sluit nu ook wanneer de gebruiker onderaan op zijn profiel klikt.
- De kleurenschemaknoppen blijven op mobiel binnen de profielkaart en de Google Wallet-knop houdt in dark mode zwarte tekst op zijn lichte achtergrond.
- De zoekdialoog heeft op mobiel een duidelijke sluitknop en sluit op desktop met de Escape-toets, ongeacht welk element focus heeft.
- Het aanpassen van kortingen op contributiefacturen veroorzaakt geen fatale PHP-fout meer; facturen met betaalde termijnen of actieve termijnbetaallinks tonen vooraf waarom een gewone kortingswijziging is geblokkeerd.
- De taartgrafieken bij **Betaalstatistieken** volgen nu het gekozen factuursoort en passen hun titels en bedragen daarop aan.
- **Contributiefacturen** telt een gekozen termijnplan direct als **In termijnen**, ook wanneer de eerste termijn nog niet is betaald.
- Het middenlabel van de contributiefacturengrafiek staat op twee regels en blijft daardoor binnen de cirkel.
- Het hoofdpercentage bij contributiefacturen telt zowel betaalde facturen als facturen in termijnen mee; beide contributiepercentages tonen één decimaal om toevallige gelijke afrondingen te voorkomen.
- Het Facturen-blok op het financiële dashboard toont alleen Concept en Achterstallig; Vervallen is verwijderd omdat die status geen actie vereist.
- Het contributieoverzicht telt ieder lid nog maar één keer wanneer oude data per ongeluk meerdere contributiecache-regels voor dezelfde persoon en hetzelfde seizoen bevat.
- **Maak facturen** verwerkt alleen leden zonder bestaande contributiefactuur, toont vooraf het exacte aantal en verdwijnt wanneer er niets te factureren is.
- De voortgang van een contributiefactuurrun telt alleen leden met een positieve contributie, in plaats van alle gepubliceerde personen te verwerken en als factuurtotaal te tonen; het open voortgangsscherm verwerkt de batches nu ook direct, zodat de run niet meer blijft wachten op de externe WordPress-cron.
- Spelersrollen met een einddatum van vandaag tellen niet meer mee voor contributie, zodat beëindigde spelers niet tijdens een factuurrun worden meegenomen; bestaande contributiecaches worden automatisch opnieuw berekend.
- Individuele Sportlink-syncs lopen niet meer vast bij contributie-invalidatie: alleen het betreffende huishouden wordt herberekend, zodat een verwijderde spelactiviteit direct wordt opgeslagen.
- Recente Club TV-uitslagen tonen de wedstrijddatum, zetten een eventuele strafschoppenstand met een duidelijk label naast de eindstand en laten geen letterblok meer zien wanneer een clublogo ontbreekt.
- Leeftijdsgebonden contributie wordt alleen berekend voor leden met een Sportlink-spelactiviteit of een actuele spelersteamrol; functiegebaseerde regels zoals Donateur blijven ook zonder spelactiviteit geldig.
- Teampagina's tonen actuele spelers en staf weer wanneer iemand ook een oudere periode bij hetzelfde team heeft.
- De teamkolom in de relatieslijst toont geen beëindigde teamkoppeling meer, zodat **Spelactiviteit zonder team** geen schijnbaar tegenstrijdige resultaten geeft.
- De relatieslijst met het filter **Spelactiviteit zonder team** laadt weer snel doordat werkhistorie één keer via de WordPress-veldlaag wordt verwerkt.
- Het formulier voor een nieuw toernooi opent zonder eerst bestaande toernooigegevens te verwachten.
- Tariefregels tonen nu duidelijke veldlabels en toernooidatums vragen geen overbodige tijd meer.

### Changed

- Het financieel dashboard toont bij factuurstatussen geen aantallen meer voor Verstuurd en Betaald; Factuurbedragen toont alleen het openstaande bedrag.
- De afgeronde melding van een contributiefactuurrun verdwijnt zodra de verwerking klaar is.
- Contributiemails tonen onder de ingestelde e-mailtekst niet langer de vaste regel om op de mail te reageren of contact op te nemen.
- De knop om een andere ouder of verzorger aan een kind toe te voegen verschijnt op **Mijn gegevens** pas nadat de ouder op **Wijzigen** heeft geklikt.
- **Mijn inschrijftaken** opent vanuit het persoonlijke menu direct de eigen planning en haalt de volledige beschikbare kalender pas op wanneer dat tabblad wordt geopend.
- **Mijn gegevens** leest per gezinslid alleen de velden die de pagina toont, in plaats van eerst het volledige persoonsdossier op te bouwen.
- De vrijwilligersdoelgroep verwerkt persoonsmetadata in begrensde groepen en ruimt alleen de lokale object-cache tussendoor op, waardoor een koude herberekening veel minder geheugen gebruikt zonder gedeelde cachewaarden te verwijderen.
- Het vrijwilligersdashboard vraagt alleen de samenvatting op die het toont en verwerkt werkhistorie één keer per vrijstellingscontrole, waardoor de response veel kleiner is en een koude herberekening minder werk doet.
- Vrijwilligersverplichtingen berekenen alle ontbrekende speler- en gezinseenheden voortaan met één gedeelde dienstscan in plaats van een volledige scan per eenheid.
- ID-only leden- en dienstqueries laden hun post- en metadatacaches voortaan als één batch, zodat koude vrijwilligers-, contributie- en datakwaliteitsberekeningen niet per record een extra databasequery uitvoeren.
- Club TV toont voortaan drie sponsorlogo's rechtsboven en vijf linksonder, met compactere logokaders; mededelingen en afbeeldingsslides tonen nu ook de groter en dichter op de klok geplaatste datum.
- De Club TV-slide met wedstrijden, velden en kleedkamers heeft voortaan de kortere titel **Wedstrijdinformatie**.
- De lege melding bij **Mijn toernooien** legt uit dat er nog geen beschikbare inschrijvingen zijn.
- Sponsorlogo's worden in alle Club TV-ontwerpen 50% groter weergegeven.
- Club TV gebruikt voortaan dezelfde tabstijl als Instellingen, met aparte tabbladen voor Players en Instellingen.
- Het formulier om een player te koppelen opent voortaan vanuit een compacte knop in een popover.

## [35.8.0] - 2026-08-25

### Added

- Beheerders zien de 50 nieuwste herleidbare accountactivatiefouten bij Beheer → Gebruikers; het volledige log wordt 12 maanden bewaard.

### Changed

- Oud-leden met een actieve sponsorrol kunnen voortaan zelf een Rondo-account activeren en handmatig worden uitgenodigd.

## [35.7.1] - 2026-08-25

### Added

- Het ledenwijzigingslog toont “Actie nodig” wanneer Sportlink een wijziging pas na handmatig herstel kan verwerken.

## [35.7.0] - 2026-08-25

### Added

- De ledenpasscanner kiest automatisch de actieve thuiswedstrijd uit het Sportlink-programma en onthoudt een handmatige keuze op het scanapparaat.
- Geldige scans worden per wedstrijd anoniem geteld als Bondslid, Verenigingslid, Businessclub of AWC-sponsor, met live totalen in de scanner.

### Changed

- QR-codes leggen het exacte type van de gekozen gewone of sponsorpas vast, zodat personen met meerdere pasrechten in de juiste statistiek terechtkomen.

### Security

- Toegangsregistraties bewaren geen persoon-ID, naam, e-mailadres, KNVB-ID of ruwe QR-code; een tijdelijke, niet-omkeerbare dubbelscancontrole wordt na 30 dagen verwijderd.

## [35.6.8] - 2026-08-25

### Added

- De Wallet-instellingen tonen de geldigheid en verloopwaarschuwing van het Apple-certificaat.
- Ledenpassen bevatten een intrekbare pasversie, zodat oude QR-codes na een wijziging niet opnieuw geldig kunnen worden.

### Changed

- QR-codes blijven standaard geldig zolang het actuele lid- of sponsorpasrecht actief is en worden bij iedere scan online gecontroleerd.
- Apple- en Google-passen tonen geen seizoen meer.
- Alleen beheerders en toegangscontroleurs kunnen QR-codes verifiëren.

### Fixed

- Oud-leden en leden met een verstreken einddatum krijgen geen spelers- of Businessclubpas meer.
- De scanner meldt expliciet wanneer geldigheid door een netwerkfout niet kan worden gecontroleerd.

## [35.6.7] - 2026-08-24

### Changed

- Bij het wijzigen van een e-mailadres vermeldt Rondo dat verwerking in Sportlink en Voetbal.nl tot een half uur kan duren.

## [35.6.6] - 2026-08-24

### Removed

- De automatische toast “Installeer AWC Rondo” wordt niet meer getoond; installeren blijft mogelijk via “App installeren” in het menu.

## [35.6.5] - 2026-08-24

### Changed

- De navigatietabs van Ruimtes gebruiken dezelfde actieve tabstijl als Instellingen.

### Fixed

- Een aangemaakte of gewijzigde reservering wordt direct in de beschikbaarheid verwerkt.

## [35.6.4] - 2026-08-24

### Fixed

- De scherminstelling heet nu definitief “Browserpresentaties” in plaats van “Browserpresentaties testen”.

## [35.6.3] - 2026-08-24

### Fixed

- Het zoekicoon in de houder- en presentatorenvelden overlapt de placeholdertekst niet meer.

## [35.6.2] - 2026-08-24

### Fixed

- De reserveringsknop blijft beschikbaar voor vrijwilligersfuncties waarvan het gekoppelde commissie- of teamtype niet expliciet in de werkhistorie staat.

## [35.6.1] - 2026-08-24

### Fixed

- Het ruimteformulier laadt nu direct de juiste gegevens wanneer een beheerder vanuit een andere ruimte naar bewerken wisselt.

## [35.6.0] - 2026-08-24

### Added

- Ouders kunnen via **Mijn gegevens** de e-mailadressen en telefoonnummers van hun eigen minderjarige kinderen aanpassen; e-mailwijzigingen blijven beschermd met verificatie en alle wijzigingen volgen de bestaande Sportlink-synchronisatie.

## [35.5.0] - 2026-08-24

### Added

- **Mijn gegevens** toont ook de andere ouder/verzorger als alleen-lezen kaart; ontbreekt die, dan kan de gekoppelde ouder bij een eigen minderjarig kind een nieuwe ouder/verzorger toevoegen.

### Changed

- Het ledenpasgedeelte sluit visueel aan op de overige gegevensregels, de wijzigknop staat vóór het persoonslabel en de labels heten voortaan **Dit ben jij** en **Jouw kind**.

## [35.4.0] - 2026-08-24

### Added

- Beheerders kunnen Ruimtes, Kleding en Club TV per site op Aan, Uit of Admin-only zetten via Instellingen → Beheer → Feature toggles.

### Changed

- Feature toggles bewaken gezamenlijk de navigatie, browserroutes en menselijke REST-toegang; Club TV-players blijven ook bij een uitgeschakelde beheerfunctie hun bestaande afspeellijsten ophalen.
- De bestaande ruimtesvlag wordt automatisch als togglewaarde gebruikt totdat de nieuwe instellingen voor het eerst worden opgeslagen.

## [35.3.1] - 2026-08-23

### Changed

- Ruimtereserveringen staan achter de sitebrede feature flag `rondo_rooms_enabled`, die standaard uit staat en navigatie, pagina, REST-routes en reserveringsgestuurde Club TV-presentaties gezamenlijk uitschakelt.

## [35.3.0] - 2026-08-23

### Added

- Vrijwilligers kunnen clubruimtes reserveren voor hun eigen commissie of jaarlaagoverleg, met beschikbaarheid, eigen reserveringen, extra presentatoren en iCalendar-downloads.
- Accommodatiebeheerders krijgen een dag- en weekoverzicht met houders, filters, beheerblokkades, wijzigingen, annuleringen, verlengingen, e-mailmeldingen en een auditgeschiedenis.
- Beheerders kunnen ruimtes, openingstijden, boekingsregels en de koppeling met een Club TV-scherm instellen.
- Reserveringsgestuurde browserpresentaties geven alleen de houder, extra presentatoren en accommodatiebeheerders toegang binnen het actuele boekingsvenster.

### Security

- Server-side vrijwilligerscontrole, kamerlocks en conflictvalidatie voorkomen onbevoegde of overlappende reserveringen; gewone beschikbaarheidsantwoorden bevatten geen persoonsgegevens.

## [35.2.3] - 2026-08-23

### Fixed

- Club TV-afbeeldingsslides schalen voortaan groot op binnen de beschikbare schermruimte zonder de afbeelding bij te snijden.

## [35.2.2] - 2026-08-23

### Changed

- Handmatige Club TV-slides tonen geen datum en klok meer; wedstrijd-, afgelasting- en uitslagenslides behouden deze tijdscontext.

### Fixed

- Club TV-playlists roteren weer volgens de ingestelde slidduur; de tiensecondenpoll voor playlistwijzigingen start de rotatietimer niet langer telkens opnieuw.

## [35.2.1] - 2026-08-23

### Changed

- De bestaande persoonskaarten onder **Mijn gegevens** hebben op de eigen kaart één knop **Wijzigen**, die de e-mail-, telefoon- en adresinstellingen in een popover opent.

### Fixed

- Verbeterde het contrast van acties, veldlabels en e-mailwaarschuwingen in **Mijn gegevens** in donkere modus.

## [35.2.0] - 2026-08-23

### Added

- Leden kunnen in **Mijn gegevens** hun e-mailadressen, telefoonnummers en het woonadres van hun gezin aanpassen; nieuwe en gewisselde e-mailadressen worden eerst via een eenmalige link geverifieerd.
- De ledenadministratie kan 24 maanden aan zelfservicewijzigingen en de bijbehorende Sportlink-status bekijken in **Wijzigingslog**.

### Changed

- Een primair e-mailadres wordt na verificatie ook doorgevoerd naar het Rondo-account en naar minderjarige kinderen die nog hetzelfde gezinsadres gebruiken.
- Het woonadres wordt als één gezinswijziging toegepast op het eigen actieve ledenprofiel en gekoppelde minderjarige kinderen, met behoud van andere adresregels.
- `Telefoon 2` blijft alleen in Rondo, omdat Sportlink dit veld niet ondersteunt; expliciet verwijderde overige contactgegevens worden wel naar Sportlink teruggesynchroniseerd.

## [35.1.0] - 2026-08-23

### Added

- Club TV-schermen kunnen per player een browserpresentatieproef inschakelen: een ingelogde gebruiker voert via `/presenteren` de tijdelijke tv-code in en deelt daarna vanuit Chrome of Edge een tabblad, venster of volledig scherm rechtstreeks via WebRTC.

## [35.0.5] - 2026-08-23

### Fixed

- **Mijn gegevens** toont nu ook het tweede e-mailadres, mobiele nummer en telefoonnummer wanneer die bij een persoon zijn opgeslagen.

## [35.0.4] - 2026-08-23

### Fixed

- Businessclubleden en sponsoren die ook Bondslid of Verenigingslid zijn en een actuele vrijwilligersfunctie hebben, kunnen bij **Mijn gegevens** kiezen tussen hun sponsorpas en een AWC-pas met die functie.

## [35.0.3] - 2026-08-23

### Fixed

- Apple Wallet- en Google Wallet-acties werken nu ook voor gewone ledenaccounts; de frontendactie via `admin-post.php` wordt niet meer door de wp-admin-blokkade naar de homepage gestuurd.

## [35.0.2] - 2026-08-23

### Fixed

- Apple Wallet- en Google Wallet-links blijven op mobiel geldig zolang dezelfde Rondo-inlogsessie actief is, zodat een bewaarde pagina niet meer met een verlopen nonce op de homepage of een foutpagina eindigt.

## [35.0.1] - 2026-08-23

### Fixed

- De beschrijving van een Apple Wallet-lidmaatschapspas gebruikt de ingestelde clubnaam, bijvoorbeeld `AWC lidmaatschapspas`, in plaats van `Rondo lidmaatschapspas`.

## [35.0.0] - 2026-08-23

### Added

- **Mijn gegevens** toont direct de beschikbare Apple Wallet- en Google Wallet-knoppen; leden met meerdere actuele rollen kiezen de rol voor hun pas in een popover.

### Changed

- Walletacties lopen via ingelogde, nonce-beveiligde persoonsacties die opnieuw controleren of het account toegang tot de gekozen persoon heeft.

### Removed

- De publieke `/lidpas/{token}`-pagina, bijbehorende publieke tokens en URL-meta, het landing-URL-endpoint en het lidpasicoon op de beheerdersweergave van een persoon zijn verwijderd.

## [34.29.0] - 2026-08-23

### Added

- Beheerders kunnen vanuit de accountkaart op een persoonspagina via de plugin User Switching naar het gekoppelde gebruikersaccount wisselen.

## [34.28.11] - 2026-08-23

### Fixed

- De stafrol `Trainer/coach` stelt het volledige gezin vrij van verplichte inschrijftaken en wijzigingen in ouderrelaties verversen de gezinsverplichting direct, ook met een persistente objectcache.

## [34.28.10] - 2026-08-22

### Changed

- Personen zoeken bij relaties en activiteitdeelnemers gebruikt nu een gedebouncete databasezoekopdracht met maximaal tien resultaten; de persoonsdetailpagina downloadt niet langer de volledige personenlijst.

## [34.28.9] - 2026-08-22

### Fixed

- Het zoekveld voor een bestaande persoon bij het toevoegen van een relatie is direct selecteerbaar en toont een laadstatus zolang de personenlijst wordt opgehaald.

## [34.28.8] - 2026-08-22

### Changed

- De volledige persoonskaart in **Mijn gegevens** gebruikt op brede schermen een compactere leesbreedte.

## [34.28.7] - 2026-08-22

### Changed

- Het ledenpasblok in **Mijn gegevens** gebruikt op brede schermen een compactere leesbreedte.

## [34.28.6] - 2026-08-22

### Changed

- Een sponsorcontact dat ook ouder is krijgt in **Mijn gegevens** het label **Contactpersoon en ouder**.

## [34.28.5] - 2026-08-22

### Fixed

- Sponsoraccounts die ook ouder zijn landen weer op **Mijn inschrijftaken**; alleen sponsoren zonder ouderrol landen standaard op **Mijn gegevens**.

## [34.28.4] - 2026-08-22

### Changed

- De sponsorweergave in **Mijn gegevens** markeert het bedrijf als **Sponsor** en de gekoppelde persoon als **Contactpersoon**.

## [34.28.3] - 2026-08-22

### Removed

- De melding “Klaar voor offline gebruik” verschijnt niet meer nadat de appcache gereed is.

## [34.28.2] - 2026-08-22

### Fixed

- Zoekvelden binnen sponsoren houden voldoende ruimte tussen het zoekicoon en de invoertekst.

## [34.28.1] - 2026-08-22

### Fixed

- Sponsornamen en namen van sponsorcontacten met een ampersand worden weer als gewone tekst getoond in plaats van als HTML-entity.

## [34.28.0] - 2026-08-22

### Added

- Sponsoren kunnen bij **Mijn gegevens** het logo van de sponsororganisatie achter hun pas toevoegen of vervangen.

### Changed

- Sponsoraccounts zonder kaderrol landen na inloggen direct op **Mijn gegevens** in plaats van **Mijn inschrijftaken**.

## [34.27.2] - 2026-08-22

### Fixed

- De accountkaart op een persoon toont alle ingebouwde en aangepaste Rondo-rollen met hun beheerlabels, waaronder de rol **Wedstrijdzaken**.

## [34.27.1] - 2026-08-22

### Fixed

- De WordPress-testopstart in CI krijgt genoeg tijd op tragere gedeelde runners, zodat een geldige release niet vóór de eigenlijke tests wordt afgebroken.

## [34.27.0] - 2026-08-22

### Added

- **Mijn gegevens** toont voor Bondslid-, Verenigingslid- en sponsorprofielen direct de juiste leden-, Businessclub- of sponsorpas, ook voor zichtbare kinderen onder 18.

### Changed

- Gebruikers met een gekoppeld persoonsprofiel houden **Mijn gegevens** in hun persoonlijke menu wanneer zij daarnaast een kader- of beheerrol hebben.

## [34.26.0] - 2026-08-22

### Added

- Overlijdensdata uit Sportlink maken personen zichtbaar als overleden en voegen een expliciete filter toe om deze historische records desgewenst in personenlijsten en exports op te nemen.

### Changed

- Overleden personen blijven met hun historische contactgegevens bewaard, maar zijn alleen-lezen, tellen niet meer als vrijwilliger en worden centraal uitgesloten van automatische communicatie.
- De ledensynchronisatie meldt hun eigen e-mailadressen veilig af bij Laposta, behalve wanneer hetzelfde adres nog bij een levende relatie hoort.

## [34.25.0] - 2026-08-22

### Added

- Beheerders kunnen een goedgekeurde stabiele en betaversie voor Rondo Player instellen en per scherm kiezen tussen stabiele updates, beta-updates of geen automatische updates.
- Gekoppelde players ontvangen uitsluitend de gekozen, expliciet goedgekeurde doelversie; ondertekende installatie, health-check en automatische rollback worden door Rondo Player uitgevoerd.

## [34.24.0] - 2026-08-21

### Added

- Beheerders kunnen een gekoppelde Club TV-player op afstand volledig uitzetten. Een bevestiging waarschuwt dat de player daarna alleen via een korte stroomonderbreking opnieuw kan worden aangezet.

## [34.23.3] - 2026-08-21

### Fixed

- Goedgekeurde IVA-certificaten en diploma's Sociale Hygiëne verlopen niet meer na vijf jaar. Bestaande oudere bewijsstukken worden daardoor direct weer als geldig behandeld; de interface benoemt beide bewijssoorten en toont geen fictieve verloopdatum meer.

## [34.23.2] - 2026-08-21

### Fixed

- Commissie-overzichten tonen hun basisgegevens direct terwijl ledentellingen apart laden; individuele commissies zoeken hun leden gericht op in plaats van alle personen te doorlopen.

## [34.23.1] - 2026-08-21

### Changed

- Een ouder/verzorger die zich via het account van een kind aanmeldt, veroorzaakt geen e-mail aan de ledenadministratie meer.

### Fixed

- Oud-leden worden alleen nog voor een seizoen meegenomen wanneer zowel `Lid sinds` als `Lid tot` aantonen dat het lidmaatschap met dat seizoen overlapte; een ontbrekende einddatum kan daardoor niet meer tot een automatische contributiefactuur leiden.
- Contributiecaches worden opnieuw berekend zodra een einddatum uit de teamhistorie is verstreken, zodat beëindigde functies niet na middernacht in de contributielijst blijven staan.
- De actie `Maak facturen` vraagt voortaan om expliciete bevestiging en de API weigert bulkfacturatie zonder die bevestiging.

## [34.23.0] - 2026-08-21

### Added

- Gekoppelde Club TV-players kunnen achteraf worden hernoemd en krijgen bewerkbare locatie-, aan/uit-tijd- en tijdzone-instellingen.

## [34.22.2] - 2026-08-21

### Fixed

- Club TV-schermen omzeilen nu de hostingcache en controleren iedere tien seconden op een nieuwe afspeellijst, zodat opgeslagen wijzigingen vrijwel direct zichtbaar worden.

## [34.22.1] - 2026-08-20

### Fixed

- Een sponsor met een al gekoppeld logo kan weer worden opgeslagen; een ongewijzigde logo-ID wordt niet langer ten onrechte als opslagfout behandeld.

## [34.22.0] - 2026-08-20

### Added

- Sponsoren hebben nu een Club TV-prioriteit: niet tonen, soms, vaak of altijd. Vaak telt driemaal mee in de rotatie; maximaal zes actieve sponsoren met logo kunnen op altijd staan.

### Changed

- De Club TV-feed bevat alleen actieve sponsoren met logo die expliciet voor weergave zijn ingeschakeld. De logoverdeling roteert ook door wanneer de playlist opnieuw begint.

## [34.21.2] - 2026-08-20

### Fixed

- Zoeken via de MCP- en REST-Ability doorzoekt team- en commissienamen nu correct via hun WordPress-titel, zonder niet-bestaande metavelden op te vragen.

## [34.21.1] - 2026-08-20

### Fixed

- De alleen-lezen Rondo Abilities zijn nu expliciet zichtbaar voor de geauthenticeerde MCP-adapter. REST-discovery en uitvoering blijven, net als MCP-uitvoering, afgeschermd door WordPress-authenticatie en de bestaande Rondo-rechten.

## [34.21.0] - 2026-08-20

### Added

- Rondo biedt nu drie getypeerde, alleen-lezen WordPress Abilities voor REST-, MCP- en AI-clients: zoeken in toegankelijke personen, teams en commissies, één record met zichtbare canonieke velden ophalen en het cliëntveilige veldcontract opvragen. Alle abilities hergebruiken de bestaande rij- en veldrechten.

### Changed

- WordPress 7.1 is nu de minimale en in CI geteste WordPress-versie, zodat Rondo de publieke Abilities API-exposure en draagbare JSON-schema's van 7.1 veilig kan gebruiken.

## [34.20.7] - 2026-08-19

### Fixed

- Alle huidige vrijwilligers worden voortaan uitgesloten van `Nieuwe leden`, ook als zij al langer vrijwilliger zijn en onlangs opnieuw lid werden.

## [34.20.6] - 2026-08-19

### Fixed

- Sorteren op `Lid sinds` en `Vrijwilliger sinds` gebruikt nu het werkelijke compacte datumformaat, zodat oplopend echt van oud naar nieuw en aflopend van nieuw naar oud sorteert in plaats van onbedoeld op voornaam.

## [34.20.5] - 2026-08-19

### Fixed

- Nieuwe vrijwilligers worden niet meer tegelijk onder `Nieuwe leden` getoond, zodat zij maar één onboardingmail ontvangen. De vrijwilligersmail heeft voorrang; nieuwe leden die al langer vrijwilliger zijn blijven wel in de ledenlijst.
- De 30- en 60-dagenvensters van Onboarding vergelijken nu met het compacte datumformaat waarin deze velden worden opgeslagen.

## [34.20.4] - 2026-08-19

### Changed

- In Onboarding zijn de kolommen `Lid sinds` en `Vrijwilliger sinds` nu sorteerbaar; de eerste klik toont de nieuwste datum bovenaan.

## [34.20.3] - 2026-08-19

### Fixed

- De geplande Sportlink-rollensync verwerkt naast functies ook actuele commissielidmaatschappen, zodat commissierollen niet meer verdwijnen en pas na een handmatige sync terugkomen.

## [34.20.2] - 2026-08-19

### Fixed

- De productie-deploy hervat nu na een tijdelijke SSH-storing bij de hostingpartij. Elke rsync- en WP-CLI-stap wordt tot drie keer geprobeerd met oplopende wachttijd, en SSH wacht niet langer minutenlang op een dode verbinding (`ConnectTimeout`/keepalive). Voorheen brak één `connect to host ...: Connection timed out` de hele deploy af, ook al was de release verder in orde.

## [34.20.1] - 2026-08-19

### Fixed

- Een nieuwe vrijwilliger uit een Sportlink-teamrooster zonder ingangsdatum krijgt de synchronisatiedatum als `Vrijwilliger sinds`, terwijl bestaande vrijwilligers zonder brondatum niet onterecht opnieuw in Onboarding verschijnen.

## [34.20.0] - 2026-08-19

### Added

- VOG-beheerders kunnen afzonderlijke vrijwilligersfuncties vrijstellen van de VOG-plicht zonder dat deze functies hun vrijwilligersstatus verliezen; een andere actieve VOG-plichtige functie houdt de persoon zichtbaar in het VOG-overzicht.

## [34.19.1] - 2026-08-19

### Fixed

- De vrijwilligersplicht-API slaat achtergebleven verwijzingen naar verwijderde personen veilig over, zodat de Laposta-sync niet door zo'n historisch ID kan vastlopen.

## [34.19.0] - 2026-08-19

### Added

- De vrijwilligersplicht kan naar Laposta worden gesynchroniseerd als numerieke segmentatiewaarde: leeg voor niet van toepassing, `-1` voor volledig vrijgesteld, `0` voor afgerond en een positief getal voor het aantal resterende inschrijftaken.

## [34.18.5] - 2026-08-19

### Fixed

- Iedereen met een gekoppeld persoonsprofiel ziet voortaan de beschikbare inschrijftaken, ook zonder eigen vrijwilligersplicht of met een oud-lidstatus; Gerwin Eefting en andere actuele ouders met gezinsplicht kunnen zich daardoor weer inschrijven.

## [34.18.4] - 2026-08-19

### Fixed

- Een eerste actieve staf- of commissierol vult voortaan automatisch `Vrijwilliger sinds` vanuit de vroegste actuele functiestart, zodat nieuwe vrijwilligers in Onboarding verschijnen; bestaande historische startdatums blijven behouden.

## [34.18.3] - 2026-08-18

### Fixed

- De tegel `Inschrijftaken vereist` op het vrijwilligersdashboard toont voortaan het netto aantal taken na commissie-, staf-, betaalde en handmatige vrijstellingen; beëindigde vrijwilligersrollen verhogen het aantal direct na verversen.

## [34.18.2] - 2026-08-18

### Fixed

- Zodra iemand oud-lid wordt, sluit Rondo alle nog actuele team-, commissie- en verenigingsfuncties af op de einddatum van het lidmaatschap; latere synchronisaties kunnen die functies niet opnieuw activeren zolang de persoon oud-lid blijft.
- De sponsormigratie verwerkt personen voortaan in een vaste volgorde, zodat de primaire contactpersoon niet willekeurig wisselt wanneer records dezelfde aanmaaktijd hebben.

## [34.18.1] - 2026-08-18

### Fixed

- Verlopen commissie- en stafrollen geven geen onterechte vrijstelling van de vrijwilligersplicht meer wanneer werkhistoriedatums compact als `YYYYMMDD` zijn opgeslagen.

## [34.18.0] - 2026-08-18

### Added

- De tab Mijn inschrijftaken biedt een iCalendar-download met alle niet-geannuleerde inschrijvingen, inclusief tijdzonecorrecte tijden en een beschrijvende link terug naar Rondo in elke afspraak.

## [34.17.7] - 2026-08-18

### Fixed

- Geannuleerde inschrijftaken blijven met hun aanmeldingen bewaard, maar zijn standaard verborgen in het aanmeldingsoverzicht, worden niet meegeteld en blijven via het statusfilter terugvindbaar.

## [34.17.6] - 2026-08-18

### Fixed

- De ontwikkeling van inschrijvingen toont nu een aantallen-as, een expliciet aantal inschrijvingen van vandaag en een doorlopende lijn tot vandaag.
- De legenda bij inschrijvingen per taaksoort klapt op smallere panelen onder de taartgrafiek en kapt lange taaknamen netjes af.

## [34.17.5] - 2026-08-18

### Fixed

- Oud-leden met een actuele ouder/verzorgerrol kunnen hun primaire e-mail en telefoon in Rondo wijzigen; de bestaande ouder-sync schrijft deze gegevens terug naar hun huidige kind of kinderen in Sportlink. Historische lidgegevens en het van het kind afgeleide adres blijven alleen-lezen.

## [34.17.4] - 2026-08-18

### Fixed

- Oud-leden met een actuele ouder/verzorgerrelatie kunnen via hun eigen bekende e-mailadres een account activeren voor hun huidige ouderrol.

## [34.17.3] - 2026-08-18

### Changed

- Het menu-item Teams gebruikt voortaan een schildicoon, zodat het beter herkenbaar is en zich onderscheidt van Sponsoren.

## [34.17.2] - 2026-08-18

### Changed

- Statistieken staat voortaan als laatste menu-item binnen de sectie Vrijwilligers.

## [34.17.1] - 2026-08-18

### Fixed

- De vrijwilligersstatistieken negeren kortstondig gecachte koppelingen naar inmiddels verwijderde personen, zodat de pagina blijft laden en alleen huidige persoonskoppelingen telt.

## [34.17.0] - 2026-08-18

### Added

- De Vrijwilligers-sectie heeft een statistiekenpagina met seizoenfilter, kerncijfers, taaksoortverdeling, bezettingsgraad, inschrijftrend, spreiding, voortgang van de vrijwilligersplicht en doorklikbare komende tekorten.
- Een afgeschermd statistieken-endpoint berekent actuele, privacyvriendelijke seizoensaggregaties uit gepubliceerde inschrijftaken en sluit geannuleerde taken uit.

## [34.16.3] - 2026-08-18

### Fixed

- Het plusmenu bij Relaties biedt de sponsorkeuze nu ook bij ouders en andere personen zonder KNVB-ID.

## [34.16.2] - 2026-08-18

### Changed

- Het plusmenu van Relaties bevat nu Sponsor als derde keuze; het losse zoekveld voor sponsorrelaties is verwijderd.

## [34.16.1] - 2026-08-18

### Changed

- Sponsorcontacten staan op een persoon voortaan als gewone relaties in de kaart Relaties; de losse kaart Sponsorrelaties is verwijderd.

## [34.16.0] - 2026-08-18

### Added

- Sponsoren hebben een websiteveld dat handmatig kan worden beheerd en vanuit Sponsit wordt gevuld.
- Rondo Sync kan beveiligde sponsorlogo's uit Sponsit ophalen en als WordPress-media aan de sponsor koppelen.

### Changed

- De sponsorlogo-import hergebruikt stabiele Sponsit bestands-ID's, slaat ongewijzigde logo's over en respecteert bestaande handmatig geplaatste logo's.

## [34.15.0] - 2026-08-18

### Added

- Sponsoren kunnen organisaties of personen zijn. Een persoonlijke sponsor heeft één gekoppeld persoonsprofiel en hoeft niet langer als fictief bedrijf te worden opgeslagen.
- De sponsorlijst kan op sponsortype worden gefilterd en toont het type per sponsor.

### Changed

- Sponsorbedrijven heet voortaan overal Sponsoren; formulieren en meldingen gebruiken type-afhankelijke namen en adreslabels.
- Onboarding, Jubilarissen en Tuchtzaken blijven in het inklapbare menu onder Relaties; Sponsoren is weer een zelfstandig hoofditem.
- Nieuwe externe sponsorpersonen worden samen met hun sponsorrelatie aangemaakt, zodat geen los sponsorcontact kan ontstaan.

## [34.14.0] - 2026-08-17

### Added

- Sponsorbedrijven zijn een zelfstandig, afgeschermd contenttype met bedrijfsadres, logo, sponsorrol, Sponsit-ID en één of meer contactpersonen.
- Sponsorbeheer kan bedrijven aanmaken, wijzigen en archiveren, bestaande personen koppelen en nieuwe externe contactpersonen direct vanuit het bedrijf toevoegen.
- De herhaalbare sponsor-migratie geeft standaard een dry-runrapport en slaat twijfelgevallen over totdat daarvoor expliciete overrides zijn aangeleverd.
- Club TV kan zes actieve sponsorlogo's per scène rouleren: twee boven en vier onder.

### Changed

- Sponsorrol en sponsorpasrecht worden afgeleid van de relatie tussen persoon en sponsorbedrijf; bestaande legacy sponsorvelden blijven tijdelijk als terugval beschikbaar.
- Personen tonen hun sponsorbedrijven als relaties. Sponsorbeheerders ontkoppelen een persoon in plaats van het persoonsrecord te verwijderen.
- Club TV gebruikt de actuele scènetitel bovenaan, toont de wedstrijddatum rechtsonder en laat technische preview- en synchronisatiestatus weg.

### Removed

- Het toevoegen van een sponsor als los persoonsrecord en het bewerken van `Sponsorrol` op een persoon zijn uit de gebruikersinterface verwijderd.

## [34.13.0] - 2026-08-17

### Added

- De Magic Login-formulier is nu ook het startpunt voor accountactivatie. Als één e-mailadres ondubbelzinnig bij één volwassen persoon zonder account hoort, maakt Rondo het account automatisch aan en stuurt direct een eenmalige inloglink.
- Gedeelde gezinsadressen met zowel bestaande als nog te activeren accounts ontvangen één e-mail met benoemde inlogknoppen en een aparte knop naar de identiteitskeuze.

### Changed

- Magic Login toont voor bekende, onbekende en gelimiteerde e-mailadressen dezelfde neutrale bevestiging en verstuurt e-mail pas nadat het browserantwoord is afgerond. Jeugdleden en adressen met meerdere mogelijke personen blijven via de bestaande veilige activatie- en ouderkeuze lopen.

## [34.12.0] - 2026-08-17

### Added

- Ouders die via het e-mailadres van een jeugdlid activeren, worden nu direct gekoppeld aan hun bestaande ouderprofiel. Is er nog geen match en heeft het kind een vrij Sportlink-ouderveld, dan maakt Rondo het ouderprofiel en de relatie automatisch aan en koppelt het nieuwe account daar meteen aan.
- Heeft het gevonden ouderprofiel al een Rondo-account, dan opent de activatielink dat account via een eenmalige Magic Login-link.

### Changed

- Alleen wanneer een ouder niet veilig automatisch kan worden gekoppeld, bijvoorbeeld omdat beide oudervelden bezet zijn, gebruikt de activatie nog de tijdelijke accountkoppeling met het kind.

## [34.12.1] - 2026-08-17

### Fixed

- Bestuursleden kunnen de Rondo-lokale informatie van commissies weer opslaan. De aparte schrijfroute accepteert uitsluitend omschrijving, taakomschrijving, tijdsinvestering, flexibiliteit en ledenlimieten; Sportlink-gegevens blijven beschermd.
- Bewerkknoppen voor commissie-informatie en aangepaste velden worden alleen getoond wanneer de gebruiker die gegevens daadwerkelijk mag wijzigen, en een mislukte opslag geeft voortaan een zichtbare foutmelding.

## [34.11.1] - 2026-08-17

### Fixed

- De detailpagina van feedback toont voortaan de toelichting bij opgeloste en afgewezen feedback, inclusief de datum van afhandeling.

## [34.11.0] - 2026-08-17

### Added

- Vrijwilligersbeheerders hebben op `/vrijwilligers/aanmeldingen` een volledig overzicht van alle huidige taakinschrijvingen. De eerstvolgende taken staan standaard bovenaan en de lijst kan op inschrijftaak of dienstmoment worden gesorteerd.

### Changed

- Het blok **Recente aanmeldingen** onder **Vrijwilligers → Inschrijftaken** toont voortaan maximaal 10 in plaats van 50 taken en verwijst naar het volledige aanmeldingenoverzicht.

## [34.10.0] - 2026-08-17

### Added

- Ledenadministratie kan vanuit de relatiekaart van een Sportlink-lid kiezen tussen een bestaande persoon en een nieuwe ouder/verzorger. Bij een nieuwe ouder worden naam, e-mailadres en optioneel telefoonnummer opgeslagen en wordt de inverse kindrelatie automatisch toegevoegd.
- Ouderrelaties tonen of de gegevens op synchronisatie wachten, in Sportlink-ouderveld 1 of 2 staan, of niet konden worden gesynchroniseerd. Rondo ververst een open persoonsdetail automatisch zolang een ouder op synchronisatie wacht.

### Changed

- Nieuwe Sportlink-ouderrelaties zijn beperkt tot twee per kind, vereisen een geldige naam en e-mailadres en voorkomen dubbele personen op e-mailadres.

## [34.9.0] - 2026-08-17

### Added

- Personenlijsten tonen voornaam en achternaam voortaan als afzonderlijke, filterbare en sorteerbare kolommen. Nederlandse tussenvoegsels blijven bij de zichtbare achternaam, maar tellen niet mee voor de alfabetische sortering.
- De kolominstellingen van de algemene personenlijst ondersteunen nu ook Voornaam, Achternaam en Organisatie. Bestaande voorkeuren en de breedte van de oude kolom Naam worden automatisch gemigreerd.

### Changed

- CSV-exports van personen, VOG, tuchtzaken, contributie en kledinguitgiftes leveren voornaam en achternaam in afzonderlijke kolommen.
- Persoonssamenvattingen in de REST API bevatten nu consequent `first_name`, `infix` en `last_name`, zodat alle lijsten dezelfde naamweergave kunnen gebruiken.

## [34.8.4] - 2026-08-17

### Changed

- Club TV combineert het wedstrijdprogramma, de veldindeling en de kleedkamerindeling voortaan in één overzicht. Iedere wedstrijd toont tijd, beide teams, hun kleedkamers en het veld bij elkaar.

## [34.8.3] - 2026-08-17

### Changed

- De Club TV-browserpreview toont voortaan het programma van de eerstvolgende zaterdag, terwijl gekoppelde players de actuele speeldag blijven gebruiken.
- Club TV-content gebruikt standaard het centrale clubgroen en de lichte clubachtergrond. Eigen achtergrond-, tekst- en accentkleuren zijn alleen actief wanneer een beheerder de nieuwe optie "Clubkleuren gebruiken" uitzet.

### Fixed

- Het ingebouwde welkomstbeeld gebruikt niet langer de oude cyaanblauwe accentkleur en donkerblauwe achtergrond.

## [34.8.2] - 2026-08-17

### Changed

- Het Club TV-scherm gebruikt voortaan het centraal ingestelde clublogo en de clubkleur in een herkenbare, rustige tv-layout. Programma, kleedkamers en uitslagen zijn typografisch aangescherpt voor leesbaarheid op afstand; sponsor- en scènekleuren blijven configureerbaar.

## [34.8.1] - 2026-08-17

### Changed

- De zijbalk scheidt persoonlijke links nu visueel van clubbeheer. De beheerpagina heet voortaan "Beheer inschrijftaken" en Profiel is alleen nog via de naam onderaan de zijbalk bereikbaar.

## [34.8.0] - 2026-08-17

### Added

- Club TV-beheerders kunnen mededelingen, sponsoruitingen, afbeeldingen, stille MP4-video's en dynamische wedstrijdscènes maken. Afspeellijsten ondersteunen volgorde, eigen speelduur, gewichten, datum-, dag- en tijdschema's, reservebeelden, schermtoewijzing en een browserpreview.
- Tijdelijke overrides kunnen de normale afspeellijst op alle of geselecteerde schermen vervangen. Players ontvangen een server-side opgelost en lokaal gecachet manifest zonder privégegevens van sponsorrelaties.
- De nieuwe machtiging `narrowcasting` geeft toegang tot content en afspeellijsten. Sponsorbeheerders kunnen uitsluitend sponsoritems beheren; player- en Sportlinkbeheer blijven voor administrators.

## [34.7.1] - 2026-08-17

### Fixed

- Gewijzigde tijden van inschrijftaken worden voor vrijwilligersbeheerders direct zichtbaar; bij elke opslag wordt ook de gegenereerde titel met de nieuwe begintijd bijgewerkt.

## [34.7.0] - 2026-08-15

### Added

- Club TV haalt programma, velden, kleedkamers, afgelastingen en recente uitslagen voortaan via een server-side Sportlink Club.Data-adapter op. Beheerders kunnen de gemaskeerde koppeling beheren en handmatig verversen; players en browserpreviews ontvangen uitsluitend genormaliseerde openbare wedstrijddata.
- Het tv-scherm roteert automatisch tussen wedstrijden van vandaag, veld- en kleedkamerindelingen, afgelastingen en recente uitslagen. De laatst geldige feed blijft lokaal en in Rondo beschikbaar tijdens een storing, met een zichtbare verouderingsmelding en een neutrale fallback na 24 uur.

## [34.6.0] - 2026-08-15

### Added

- Beheerders kunnen het echte Club TV-scherm vanuit Rondo in een nieuw browsertabblad voorvertonen zonder eerst een Raspberry Pi of playercredential te koppelen. De voorbeeldconfiguratie gebruikt de live clubnaam, maar is alleen beschikbaar binnen een aangemelde beheerderssessie.

## [34.5.0] - 2026-08-15

### Added

- Beheerders kunnen Raspberry Pi-players voor Club TV met een tijdelijke activatiecode koppelen, hun online status en player-versie volgen, de tv via veilige HDMI-CEC-commando's aan- of uitzetten, het beeld of de player herstarten en een toegang direct intrekken. De openbare tv-weergave bewaart het laatst bekende pilotbeeld lokaal wanneer de verbinding wegvalt; device tokens worden alleen gehasht in Rondo opgeslagen.

## [34.4.2] - 2026-08-15

### Fixed

- De uitleg bij het oplossen of afwijzen van feedback wordt niet langer ten onrechte als rode validatiefout getoond, waardoor de statuswijziging weer kan worden opgeslagen.

## [34.4.1] - 2026-08-14

### Fixed

- De samenvoegdialoog zoekt personen nu direct op de server en kan ook een exact profielnummer openen. De dialoog hoeft daardoor niet langer eerst duizenden personen te laden en de zoekstatus blijft niet meer als grijze laadblokken staan. Het zoekicoon overlapt de invoertekst niet meer.
- De service worker wordt via WordPress op `/sw.js` aangeboden. Daardoor kan hij de volledige applicatie beheren zonder afhankelijk te zijn van een `Service-Worker-Allowed`-header die SiteGround niet op het statische themabestand toepaste.

## [34.4.0] - 2026-08-14

### Added

- Beheerders kunnen dubbele personen vanaf de persoonspagina gecontroleerd samenvoegen. De dialoog laat kiezen welk profiel blijft bestaan, combineert lege velden, contactgegevens, adressen, rollen en lijstvelden, en vraagt per afwijkende waarde welke versie bewaard moet blijven. Verschillende stabiele externe IDs of twee gekoppelde accounts blokkeren de actie. Relaties, inschrijftaken, todos, tuchtzaken, facturen, kledinguitgiftes, tijdlijnreacties, bijlagen en het gekoppelde account verhuizen mee; het dubbele profiel gaat met een auditverwijzing naar de prullenbak. Integraties kunnen die verwijzing gebruiken om opgeslagen persoon-ID's naar het hoofdprofiel om te zetten zonder het dubbele profiel opnieuw aan te maken.

## [34.3.0] - 2026-08-14

### Added

- De personenlijst bundelt lidstatus, KNVB-status en de overlappende rollen ouder/verzorger, vrijwilliger, sponsor en contact in één filtergroep **Kenmerken**. Meerdere rollen zijn tegelijk selecteerbaar en worden gecombineerd; de ouderrol wordt afgeleid uit actuele ouder/verzorger-relaties. Een standaard zichtbare kolom toont dezelfde kenmerken als compacte labels.

## [34.2.6] - 2026-08-08

### Fixed

- Dienstnamen met een streepje of apostrof toonden de HTML-code in plaats van het teken: "Gastheer/gastvrouw &#8211; Bestuurslid van dienst" in plaats van "Gastheer/gastvrouw – Bestuurslid van dienst". WordPress' `wptexturize()` zet een los streepje om in `&#8211;`, en die code werd zowel in de titel van uitgerolde inschrijftaken opgeslagen als ongedecodeerd naar het scherm gestuurd. Titels die worden opgeslagen, gemaild of als platte tekst naar de client gaan gebruiken nu de onbewerkte titel; de dienstenschermen decoderen wat er alsnog binnenkomt.

## [34.2.5] - 2026-08-05

### Fixed

- Handmatig aangemaakte inschrijftaken met de standaardstatus "open" verdwijnen niet langer uit zowel de leden- als beheerkalender. De expliciet gekozen standaardstatus wordt nu echt opgeslagen; bestaande taken zonder statusregel worden overeenkomstig die standaard als open behandeld.

## [34.2.4] - 2026-08-05

### Changed

- De Kaderlijst wordt per identieke zichtbaarheidsscope een dag server-side gecachet en automatisch ververst bij wijzigingen aan personen of teams. Leeftijdsgroepcoördinatoren en huishoudens delen nooit gegevens buiten hun eigen scope; aflopende functies krijgen door de dagelijkse cachesleutel vanzelf een verse lijst. De handmatige verversknop omzeilt alleen de eigen scopecache.
- Een koude Kaderlijst-opbouw leest voortaan uitsluitend de tien velden die de tabel werkelijk gebruikt, in plaats van alle geregistreerde persoonsvelden en repeaters te serialiseren.

## [34.2.3] - 2026-08-05

### Fixed

- De keuzelijst "Vereiste commissie" bij een inschrijftaak toont weer alle commissies. Het formulier riep de commissie-opvraag aan via de verkeerde API-helper en verborg de fout, waardoor alleen "\u2014 geen \u2014" zichtbaar bleef. Laden, fouten en een werkelijk lege lijst hebben nu ieder een duidelijke status.
## [34.2.2] - 2026-08-03

### Fixed

- De tijd van een inschrijftaaksjabloon wijzigen verplaatst nu de uitgerolde inschrijftaken in plaats van ze te verdubbelen. Voorheen bleef de oude reeks staan naast de nieuwe — een sjabloon van 07:45 naar 08:00 verzetten leverde elke zaterdag van het seizoen twee taken op. Taken met inschrijvingen, handmatig aangepaste en geannuleerde taken blijven zoals altijd behouden.
- "Opnieuw uitrollen" en het opslaan van een sjabloon lopen nu tot het einde van het seizoen, net als de nachtelijke cron. Met het oude venster van 93 dagen bleef de verouderde staart van een gewijzigd sjabloon achter buiten dat bereik.
- Sjablonen met een tijd inclusief seconden (`14:00:00`, zoals wp-admin die opslaat) leverden onbruikbare datums op (`2027-03-06 14:00:00:00`). Elke daaruit uitgerolde inschrijftaak kreeg daardoor de titel "01-01-1970 00:00".

## [34.2.0] - 2026-08-03

### Changed

- Een inschrijftaaksjabloon verwijderen ruimt nu ook de uitgerolde inschrijftaken op. Toekomstige, onaangepaste taken zonder inschrijvingen worden mee verwijderd; taken met inschrijvingen, handmatig aangepaste of geannuleerde taken en taken in het verleden blijven bestaan en worden losgekoppeld van het (verdwenen) sjabloon. Voorheen bleven alle uitgerolde taken als wezen achter met een verwijzing naar een sjabloon dat niet meer bestond.
- De nachtelijke uitrol-cron ruimt voortaan eerst wees-taken op: uitgerolde inschrijftaken waarvan het sjabloon al (vóór deze release) verwijderd was, worden volgens dezelfde regels verwijderd of losgekoppeld. Het aantal wordt in de log vermeld.

## [34.1.4] - 2026-08-03

### Fixed

- De dienstenkalender crashte in Safari met "Invalid time value" bij het aanklikken van een dag met inschrijftaken: de opgeslagen tijden (`2026-09-05 09:00:00`) werden rechtstreeks aan date-fns doorgegeven en Safari kan dat formaat niet parsen. Alle dienst-tijden lopen nu door een browser-onafhankelijke parser die ongeldige of ontbrekende waarden als "—" toont in plaats van de pagina te breken.

## [34.1.3] - 2026-08-02

### Fixed

- De kaart "Inschrijftaken" op de profielpagina stond los onder alle andere blokken, met een groot gat boven zich. De kaart was een derde direct kind van de twee-koloms grid en viel daardoor in een eigen rij; hij staat nu in de linkerkolom onder de adressen en extra velden.

## [34.1.2] - 2026-08-02

### Fixed

- Diensten zonder aanmeldingen konden als "Ingevuld" verschijnen met een spookaanmelding: een ontbrekende of lege `assigned_persons`-metarij telde als één deelnemer. Alle lezers gebruiken nu één gedeelde helper die alleen echte, unieke persoon-ids telt, waardoor deze plekken weer correct als open worden getoond en weer beschikbaar zijn voor inschrijving.

## [34.1.1] - 2026-08-02

### Fixed

- Het dashboard crashte met "Invalid time value" zodra een verjaardagsherinnering een compact opgeslagen geboortedatum (`20110802`) bevatte. Herinneringen leveren geboortedata nu altijd canoniek (`2011-08-02`) aan, en het dashboard rendert een onleesbare datum voortaan als lege tekst in plaats van de hele app te breken.

## [34.1.0] - 2026-08-02

### Added

- De inschrijftakenkalender op Vrijwilligers → Inschrijftaken toont per dienst wie er is ingeschreven, met een klikbare link naar elk profiel.

## [34.0.3] - 2026-08-02

### Fixed

- Verjaardagen verschijnen weer op het dashboard en in de wekelijkse samenvatting. De verjaardagsquery accepteerde alleen geboortedata met streepjes (`2011-08-02`), terwijl Rondo ze zelf compact opslaat (`20110802`). Daardoor viel vrijwel elk actief lid stil weg: op een willekeurige dag toonde het blok Verjaardagen 1 van de 57 leden met een verjaardag in de komende twee weken.
- Leden die op 29 februari jarig zijn verschijnen nu ook in niet-schrikkeljaren, met 1 maart als vervangende datum. Voorheen verdwenen ze drie jaar op de vier volledig uit de verjaardagslijst. Dashboard en samenvatting kiezen daarbij gegarandeerd dezelfde dag.

### Changed

- Het blok Inschrijftaken op individuele profielen is één kolom breed, toont de persoonlijke en gedeelde gezinsplicht voor het huidige seizoen en houdt rekening met gezinskorting en vrijstellingen.

## [34.0.0] - 2026-08-01

### Added

- Rondo beheert alle domeinvelden nu zelf via een centrale PHP-registry, een canoniek `fields`-REST-contract en native WordPress-metadata. Daaronder vallen ook repeaters, media, relaties, datums en dynamische velden.
- Beheercommando's kunnen opgeslagen veldnamen controleren en migreren en dynamische velddefinities exporteren, importeren en veilig back-uppen.

### Changed

- De React-app, demo-import/export, onderhoudsscripts en rondo-sync lezen en schrijven uitsluitend canonieke snake_case-namen onder `fields`; wijzigingen kunnen als gedeeltelijke update worden verstuurd.
- Dynamische velddefinities staan in een versiegebonden WordPress-optie met vaste identiteiten en opslagkeys. Deactiveren verwijdert geen waarden.
- CI en de volledige PHP-testsuite draaien zonder externe veldplugin. De documentatie beschrijft de native registry, opslag, veldworkflow, uitrol en terugval.

### Fixed

- Oud-leden tellen niet mee voor gezinskorting; een wijziging van de oud-lidstatus vernieuwt ook de contributiecaches en kortingsposities van het actieve huishouden.

### Removed

- Het publieke `acf`-responseveld, ondersteuning voor `acf`-writes, alle runtime-helper- en hookafhankelijkheden, plugininstallatie/licentiecode, en de map `acf-json/`. Oude writes krijgen een gerichte HTTP 400 met `fields` als vervanging.

## [33.86.0] - 2026-08-01

### Added

- Vrijwilligersbeheerders kunnen op de pagina Vrijstellingen een persoon zoeken en een handmatige vrijstelling toevoegen, wijzigen of intrekken, inclusief reden en optioneel seizoen.

## [33.85.8] - 2026-08-01

### Changed

- De vrijwilligerspagina toont onder de titel alleen nog de instelbare clubtekst; de vaste seizoenszin is verwijderd en er is meer ruimte tot de link "Mijn certificaten".

## [33.85.7] - 2026-08-01

### Added

- Gebruikers die met een inloglink werken of hun huidige wachtwoord niet kennen, kunnen vanuit hun profiel een beveiligde eenmalige link aanvragen om een wachtwoord in te stellen.

## [33.85.6] - 2026-08-01

### Changed

- De clubspecifieke uitleg op de vrijwilligerspagina staat nu in de subtitel onder de paginatitel; het losse lichtblauwe informatieblok is verwijderd.

## [33.85.5] - 2026-08-01

### Fixed

- De vrijwilligerspagina neemt bij een gezinsplicht nu de vrijstelling van alle verantwoordelijke ouders/verzorgers mee, ook wanneer een ouder tijdelijk via het account van een kind is aangemeld.

## [33.85.4] - 2026-08-01

### Changed

- De knop "App installeren" staat niet meer in de desktop-sidebar; op mobiel blijft de installatie-optie beschikbaar.

### Fixed

- De naam onderaan de sidebar gebruikt nu de gekoppelde persoonsnaam, zodat een tussenvoegsel correct tussen voor- en achternaam staat.

## [33.85.3] - 2026-08-01

### Changed

- De link "Je wachtwoord vergeten?" staat nu gecentreerd onder het inlogformulier.
- Het "Nog geen account?"-blok verschijnt alleen nog op het hoofdinlogscherm, niet meer op het inloglink-formulier, de bevestiging daarvan of de wachtwoord-vergeten-pagina's.

## [33.85.2] - 2026-08-01

### Fixed

- Het overbodige instructiebericht bovenaan het inloglink-formulier is verborgen; de bevestiging na verzenden blijft zichtbaar.

## [33.85.1] - 2026-08-01

### Fixed

- De opmaak van het "Nog geen account?"-blok op de inlogpagina werd overschreven door de stijl-reset van WordPress zelf.

## [33.85.0] - 2026-08-01

### Changed

- De inloglink-knop heet nu "Mail mij een inloglink" en legt eronder uit hoe de functie werkt.
- Het inlogveld heet nu "E-mailadres" in plaats van "Gebruikersnaam of e-mailadres"; inloggen met gebruikersnaam blijft werken.
- De verwijzing naar de activatiepagina staat nu onder het inlogformulier, met de kop "Nog geen account?".
- "Onthoud mij" staat altijd aan; het selectievakje is verborgen.
- De taalwissel-knop op de inlogpagina volgt nu de clubkleuren.

## [33.84.1] - 2026-08-01

### Added

- Read-only production preflight commands export all dynamic ACF definitions with storage/population counts and audit saved field identifiers before the 34.0.0 cutover, without exposing stored values.

## [33.84.0] - 2026-08-01

### Added

- De inlogpagina toont een verwijzing naar de activatiepagina voor leden die nog geen account hebben.

### Fixed

- De Magic Login-teksten op de inlogpagina ("or", "Send me the login link" en de bijbehorende meldingen) worden nu in het Nederlands weergegeven. De plugin levert zelf geen Nederlandse vertaling mee.

## [33.83.1] - 2026-08-01

### Changed

- De inlogpagina toont de sitetitel (de applicatienaam) onder het logo in plaats van de geconfigureerde clubnaam.

## [33.83.0] - 2026-08-01

### Changed

- De inlogpagina gebruikt voortaan het geconfigureerde clublogo en de clubkleuren (accentkleur uit de instellingen) in plaats van het standaard Rondo-logo en de vaste cyaan kleuren. Zonder configuratie blijft de bestaande Rondo-huisstijl gelden.

## [33.82.5] - 2026-07-31

### Changed

- De IVA-upload vraagt leden voortaan bij voorkeur het originele PDF-bestand te gebruiken en legt uit dat foto's, screenshots en certificaten Sociale Hygiëne handmatig worden beoordeeld.

### Fixed

- Automatische IVA-goedkeuring herkent naast de bestaande NOC*NSF- en "Voor elkaar"-PDF's nu ook het nieuwe TCPDF-certificaatformaat van VrijwilligerswerkNL, inclusief de bekende onvolledige naamtekst van dat formaat.

## [33.82.4] - 2026-07-31

### Fixed

- Het dashboard werkt de takenwidget en het aantal open taken direct bij nadat een taak is afgerond, heropend of gewijzigd, ook wanneer de server een persistente WordPress-objectcache gebruikt.

## [33.82.3] - 2026-07-31

### Changed

- De vrijwilligerskalender toont maanden uit een nog gesloten inschrijfperiode pas zodra leden zich voor die periode kunnen aanmelden. Vrijwilligerscoördinatoren blijven in de beheerkalender het volledige seizoen vooruitzien.

## [33.82.2] - 2026-07-31

### Fixed

- **Oud-leden tellen niet meer mee voor gezinskorting.** Alleen actieve jeugdleden op hetzelfde adres bepalen voortaan de kortingsvolgorde. Als iemand oud-lid wordt, worden ook de contributiecaches en kortingsposities van de overige gezinsleden ongeldig gemaakt; achtergebleven korting op het oud-lid zelf wordt genegeerd en opgeruimd.

## [33.82.1] - 2026-07-31

### Changed

- Het migratieplan voor het verwijderen van ACF kiest nu voor een tijdelijk dubbel REST-contract: `acf` en het nieuwe `fields` kunnen naast elkaar bestaan terwijl de app en synchronisatie overstappen. Daarna verdwijnt eerst het publieke `acf`-contract en pas vervolgens de interne pluginafhankelijkheid, met omschakelingen per posttype en afzonderlijke terugvalmogelijkheden.

## [33.82.0] - 2026-07-31

### Added

- **Wie feedback instuurt die we niet gaan doen, hoort dat nu met uitleg.** Afgewezen feedback verdween stilletjes uit beeld: de inzender zag hooguit een status veranderen en kreeg nooit te horen waarom. Bij het afwijzen vraagt Rondo nu om een Nederlandse toelichting, en die gaat als mail naar de inzender — met de titel van zijn feedback, de uitleg onder "Waarom we dit niet doen", en de uitnodiging om gerust nieuwe feedback te sturen. Net als bij opgeloste feedback krijgt niemand die mail twee keer.

### Changed

- Het venster voor het oplossen van feedback doet nu ook het afwijzen, zodat beide om dezelfde soort uitleg vragen en er niets uiteen kan lopen.
- `wp rondo feedback set-status ... declined` accepteert `--reason` voor diezelfde toelichting.

## [33.81.3] - 2026-07-31

### Fixed

- **Eén geüpload IVA-certificaat levert nog maar één mail per beoordelaar op.** Wie op "Certificaat uploaden" drukte, zag de knop niet uitgeschakeld raken en ook geen "Bezig met uploaden…" verschijnen, dus werd er nog een keer geklikt. Elke klik was een volledige upload, en elke upload mailde alle tien beoordelaars: in het logboek staat één lid met vier uploads binnen vier seconden, goed voor veertig mails. De knop doet nu wat hij hoort te doen, en de melding wordt daarnaast aan de serverkant tien minuten lang niet herhaald voor hetzelfde lid.

## [33.81.2] - 2026-07-31

### Changed

- **Een certificaat Sociale Hygiëne telt net zo goed als een IVA-certificaat.** Dat was altijd al zo, maar nergens stond het, dus wie er al een had ging alsnog de e-learning van NOC*NSF doen. Op je eigen certificaatpagina, in de melding dat je nog niet achter de bar kunt, en in de welkomstmail staat nu dat we het ook accepteren. Op de beoordeelpagina staat het er voor de bestuurslid kantine bij, zodat zo'n certificaat niet per ongeluk wordt afgekeurd.

## [33.81.1] - 2026-07-31

### Fixed

- **Aanhalingstekens in feedbacktitels komen niet langer als code in je mailbox aan.** Een feedbackitem met een apostrof of aanhalingsteken in de titel leverde een mail op met een onderwerp als "Je feedback is opgelost: Kopje &#8216;betaalde vrijwilliger&#8217; verwijderen". De titel wordt bij het opmaken voorzien van echte krulaanhalingstekens, maar die werden daarna niet teruggelezen naar gewone tekst. Dat gebeurt nu wel — zowel in de mail dat je feedback is opgelost als in de melding aan de beheerder dat er nieuwe feedback binnen is.

## [33.81.0] - 2026-07-30

### Added

- **Rondo staat nu als app met het AWC-clublogo op je telefoon.** Wie Rondo op het beginscherm zette, kreeg tot nu toe een vaag Rondo-logo op een zwarte tegel — op de iPhone omdat het pictogram doorzichtig was en iOS dat opvult met zwart, en op elk toestel omdat alle formaten werden vergroot vanuit een plaatje van 145 pixels. De pictogrammen komen nu uit het AWC-clubembleem in vectorvorm, op een lichtgroene achtergrond, in de vier formaten die iOS en Android nodig hebben. Het is je eigen club die op je beginscherm staat, niet een productlogo.
- **"App installeren" staat voortaan gewoon in het menu.** De uitnodiging om Rondo te installeren verscheen alleen vanzelf, na een aantal bezoeken, en verdween een week lang zodra je hem wegklikte. Wie de app wél wilde, had geen knop om op te drukken. Die staat nu onderin het zijmenu, en legt per apparaat uit waar je browser de installatieknop verstopt — ook op de iPhone, waar geen enkele website dat zelf kan regelen.

### Changed

- **De app heet nu overal "AWC Rondo".** De naam op het beginscherm en in de installatievensters stond vast ingesteld op "Rondo Club", terwijl de sitenaam allang "AWC Rondo" was. Die naam wordt nu overal uit de site-instellingen gelezen, dus de demo-omgeving houdt vanzelf haar eigen naam.
- Een geïnstalleerde app opent nu direct op het dashboard in plaats van via een omleiding, en toont bij het opstarten dezelfde kleur als het pictogram.

### Fixed

- **De installatieknop van Chrome en Edge verscheen nooit.** Android en desktop laten pas een installatieknop zien als de site een actieve service worker heeft. Die werd sinds een opruimactie in de code nergens meer aangemeld, waardoor de knop in de adresbalk en de installatiemelding op Android al die tijd zijn uitgebleven. Hij wordt weer aangemeld — en werkt nu ook echt voor de hele site in plaats van alleen voor de map met bestanden, waardoor offline gebruik pas nu kan werken.
- **Voorkomen dat de offlinepagina de hele app zou vervangen.** In de bestaande instellingen stond de offlinepagina klaar als antwoord op élk paginaverzoek, ook met een werkende internetverbinding. Zodra de service worker weer actief werd, zou iedereen "je bent offline" te zien krijgen in plaats van Rondo. De offlinepagina verschijnt nu alleen nog als het netwerk daadwerkelijk niet reageert.
- Het installatievoorstel werd geteld per keer dat de pagina volledig werd herladen, wat in Rondo vrijwel nooit gebeurt — daardoor verscheen het in de praktijk zelden. Het telt nu gewone klikken door de app.

## [33.80.2] - 2026-07-30

### Changed

- De PHP-testsuite draait nu automatisch mee bij elke wijziging, naast de bestaande controles op codestijl en de frontend-build. De suite was niet uit te voeren en daardoor jarenlang niet gedraaid; hij is nu volledig groen (389 tests) en een falende test blokkeert voortaan een uitrol naar productie. Alleen intern van belang: aan de applicatie zelf verandert niets.

## [33.80.1] - 2026-07-30

### Fixed

- **Zoeken en het dashboard toonden leden aan iedereen die was ingelogd.** Wie geen enkel lid mag inzien, kreeg via de zoekfunctie toch alle namen te zien, en op het dashboard zowel het totale ledenaantal als de laatst toegevoegde leden met naam en toenaam. De oorzaak: deze schermen stellen hun resultaten zelf samen met een WordPress-functie die de afscherming standaard uitschakelt, waardoor de bestaande beperking per leeftijdsgroep of huishouden werd overgeslagen. Zoekresultaten, "recent toegevoegd", "recent contact" en de dashboardtellingen houden zich nu wél aan die beperking. Voor de ledenadministratie, het bestuur en andere rollen die de hele vereniging mogen zien verandert er niets.

## [33.80.0] - 2026-07-30

### Added

- **Het hele seizoen wordt nu vooruit ingepland en is in één keer zichtbaar.** Tot nu toe rolde de planning steeds maar drie maanden vooruit: inschrijftaken van na die periode bestonden simpelweg nog niet, waardoor coördinatoren het voorjaar niet konden voorbereiden en leden niet konden zien wat eraan kwam. De nachtelijke uitrol loopt nu tot en met 30 juni, en de kalender toont standaard het volledige clubjaar van augustus tot en met juni.
- **Inschrijven gaat per seizoenshelft open.** Inschrijftaken van juli tot en met december staan meteen open; die van januari tot en met juni gaan open op een datum die het bestuur zelf instelt — standaard 1 november. Leden zien de inschrijftaken van de tweede helft wél al staan, met de datum erbij ("Vanaf 1 november"), zodat duidelijk is dat ze eraan komen en wanneer ze te claimen zijn. Dagen die nog niet open zijn, kleuren grijs in plaats van rood: er valt immers nog niets te doen. De datum stel je in bij Instellingen → Club onder "Tweede seizoenshelft opent op".
- Coördinatoren kunnen wél het hele seizoen vooruit iemand indelen — het inschrijfvenster geldt alleen voor leden die zichzelf aanmelden, niet voor het plannen zelf.

## [33.79.0] - 2026-07-30

### Added

- **Vrijwilligerscoördinatoren kunnen zelf iemand indelen op een inschrijftaak.** Tot nu toe kon alleen het lid zich zelf aanmelden via `/vrijwillig`, waardoor leden zonder account, zonder e-mailadres of met alleen een telefoon buiten het systeem vielen. Op de pagina van een inschrijftaak zit nu "Iemand indelen": zoek op naam, kies de persoon, klaar. De ingedeelde persoon krijgt dezelfde bevestigingsmail met agenda-uitnodiging als bij een eigen aanmelding en kan zich daarna ook gewoon zelf afmelden. Bij de zoekresultaten is direct te zien wie er niet ingedeeld kan worden en waarom — bijvoorbeeld een ontbrekende VOG of IVA. Die eisen gelden namelijk onverkort: een coördinator legt een afspraak vast en zet het beleid niet buiten werking. Overlapt de inschrijftaak met een andere aanmelding van dezelfde persoon, dan volgt eerst een waarschuwing. Bij elke indeling wordt vastgelegd wie het gedaan heeft en wanneer.

### Changed

- Aanmeldingen van een inschrijftaak kunnen niet langer rechtstreeks als veld worden opgeslagen; dat liep om alle controles heen (capaciteit, certificaten, de bevestigingsmail, en de mogelijkheid voor het lid om zich af te melden) en koppelde een uitgerolde inschrijftaak los van zijn sjabloon.

## [33.78.5] - 2026-07-30

### Added

- **Vrijwilligerscoördinatoren kunnen contactgegevens en foto's van leden corrigeren.** Coördinatoren lopen doorlopend tegen verkeerde telefoonnummers en e-mailadressen aan en moesten daarvoor tot nu toe de ledenadministratie inschakelen. Ze mogen nu e-mailadressen, telefoonnummers, adressen en de profielfoto aanpassen — precies de velden die ook terugsynchroniseren naar Sportlink. Alle overige velden blijven onbewerkbaar, en nieuwe leden aanmaken of leden verwijderen kan een coördinator nog steeds niet. Oud-leden blijven volledig alleen-lezen.

### Changed

- De veldbegrenzing voor sponsorbeheerders en vrijwilligerscoördinatoren wordt nu door één controle afgehandeld in plaats van twee losse. Een rol die beide bevoegdheden heeft, kan daardoor zowel de sponsorvelden als de contactgegevens bewerken; met twee aparte controles blokkeerden die elkaar volledig. Ook worden kernvelden van een profiel (zoals de status en de titel) nu expliciet beschermd tegen wijziging door rollen die alleen bepaalde velden mogen bewerken.

## [33.78.4] - 2026-07-30

### Changed

- **Vrijwilligerscoördinatoren zien voortaan alle leden.** Diensten worden bemenst vanuit de hele vereniging, terwijl een coördinator met een leeftijdsgroep-beperking juist het grootste deel van de mensen die zij moeten inroosteren niet kon zien. De `vrijwilligers`-bevoegdheid werkt nu net als de andere beheerbevoegdheden: geen leeftijdsgroep-filter meer. Dit geldt alleen voor het inzien van leden — bewerken blijft ongewijzigd, en de financiële, ondersteunings- en sponsorvelden blijven afgeschermd (zie 33.78.3). Een neveneffect: de kaderlijst toont voor deze rollen nu de hele vereniging in plaats van alleen de eigen leeftijdsgroepen.
- De lijst met beheerbevoegdheden in Instellingen → Beheer → Capabilities komt nu van de server in plaats van uit een handmatig bijgehouden kopie in de frontend. Die kopie liep achter, waardoor het scherm de leeftijdsgroep-instelling van een rol niet altijd opruimde wanneer die rol een beheerbevoegdheid kreeg.

## [33.78.3] - 2026-07-30

### Changed

- **Financiële en interne velden op een persoon zijn niet langer voor iedereen zichtbaar.** Wie een lid mag zien, zag tot nu toe automatisch álle velden van dat lid — ook de financiële blokkade, de contributiesaldi, het FreeScout-nummer en de Sponsit-koppelingen. Vanaf nu horen die velden bij een eigen bevoegdheid: financiële gegevens zijn zichtbaar voor de penningmeester (en wie financiën mag inzien), FreeScout en onboardingmomenten voor de ledenadministratie en beheerders, en de Sponsit-velden voor sponsorbeheerders. Dit geldt overal waar persoonsgegevens worden opgehaald, inclusief de ledenlijst. Filteren of sorteren op een veld dat je niet mag zien werkt niet langer — anders was de waarde alsnog af te leiden uit de zoekresultaten. Het KNVB-veld "wacht op overschrijving" blijft voor iedereen zichtbaar: dat is ledenadministratie, geen financiën.
- **Notities en activiteiten bij een persoon zijn voorbehouden aan de ledenadministratie en financiën.** Notities bevatten vrije tekst en dus regelmatig financiële of vertrouwelijke informatie, die niet per veld af te schermen is. Ze zijn daarom nu een eigen bevoegdheid in plaats van iets dat je er automatisch bij krijgt zodra je een lid mag inzien. Voor onder anderen FairPlay-, VOG- en vrijwilligersrollen vervallen notities en activiteiten hiermee. De tijdlijn blijft voor iedereen bereikbaar en toont je eigen taken bij die persoon; alleen de notities, activiteiten en gelogde e-mails verdwijnen eruit. Bestaande notities blijven gewoon bewaard.

## [33.78.2] - 2026-07-30

### Changed

- Het uploaden van een IVA-certificaat is robuuster gemaakt. Het certificaat wordt nu uitgelezen vóórdat er iets wordt opgeslagen, en als het koppelen aan het profiel onverhoopt misgaat worden het bestand en de bijlage automatisch opgeruimd in plaats van als losse restanten achter te blijven. Een mislukte notificatiemail aan de kantinebeheerder laat een geslaagde upload niet langer als fout terugmelden.

## [33.78.1] - 2026-07-30

### Fixed

- Het uploaden van een IVA-certificaat werkte sinds 29 juli niet meer: elke upload liep vast op een serverfout. De automatische certificaatcontrole verwees naar de verkeerde namespace, waardoor de upload afbrak nadat het bestand al was opgeslagen maar vóórdat het aan het lid werd gekoppeld. Leden kregen daardoor een foutmelding en de kantinebeheerder ontving geen beoordelingsverzoek. Uploads werken weer, inclusief de automatische goedkeuring.

## [33.78.0] - 2026-07-29

### Added

- Facturen kunnen nu als **Vervallen** worden gemarkeerd wanneer ze niet meer betaald hoeven te worden (bijvoorbeeld bij kwijtschelding), in plaats van ze onterecht als betaald te markeren. Verstuurde en achterstallige facturen krijgen hiervoor een knop "Laat vervallen" op de factuurpagina; bestaande Mollie-betaallinks worden daarbij gedeactiveerd en de publieke betaalpagina toont een melding dat de factuur vervallen is. Een vervallen factuur kan worden geheractiveerd, telt niet meer mee als openstaand, ontvangt geen herinneringen meer en toont wie de factuur wanneer heeft laten vervallen. (feedback #8658)

## [33.77.0] - 2026-07-29

### Added

- Automatische verificatie van IVA-certificaten: officiële NOC*NSF-certificaten (e-learning "Voor elkaar") worden bij upload uitgelezen. Als de naam op het certificaat overeenkomt met het lid en de behaaldatum maximaal 2 jaar oud is, wordt het certificaat direct goedgekeurd — zonder handmatige beoordeling door de kantinebeheerder. De datum op het certificaat vervangt daarbij de handmatig ingevoerde datum. Niet-herkende bestanden volgen het bestaande beoordelingsproces.

## [33.76.3] - 2026-07-29

### Changed

- De productie-uitrol gebruikt de Node 24-native v8 van GitHub's download-artefactactie, zodat de deployment zonder runtime-verouderingswaarschuwingen wordt uitgevoerd.

## [33.76.2] - 2026-07-29

### Changed

- GitHub Actions gebruikt nu Node 24-compatibele artefactacties. De PHP-controle installeert Composer-afhankelijkheden rechtstreeks, zodat automatische deployments geen verouderde Node 20-actions meer aanroepen.

## [33.76.1] - 2026-07-29

### Changed

- Productiedeployments worden na geslaagde lint- en buildcontroles automatisch door GitHub Actions uitgevoerd wanneer een commit `main` bereikt. GitHub bouwt een reproduceerbaar release-artefact, bewaart dit 30 dagen, controleert de uitrol en ondersteunt handmatig terugrollen naar een eerdere commit op `main`.
- De lokale deploytool accepteert nu rechtstreeks omgevingsvariabelen en vooraf gebouwde releases; `.env` blijft alleen beschikbaar als noodoplossing voor lokale deployments.

## [33.76.0] - 2026-07-29

### Added

- Het ingestelde WordPress-administratieadres ontvangt bij ieder nieuw feedbackitem een eenmalige, opgemaakte e-mail met de indiener, het type, project, prioriteit, beschrijving en een directe link naar de feedback. Een fout bij het verzenden blokkeert het opslaan van de feedback niet.

## [33.75.1] - 2026-07-29

### Removed

- Het ongebruikte filter **Betaalde vrijwilliger** is verwijderd van de pagina **Vrijstellingen**. (feedback #9263)

## [33.75.0] - 2026-07-22

### Changed

- De Mollie-integratie probeert een API-verzoek nu automatisch opnieuw als Mollie aangeeft dat de aanvraaglimiet is bereikt (HTTP 429), met oplopende wachttijd. Dit sluit aan op de nieuwe API-rate limits van Mollie; betaallinks aanmaken en webhookverwerking blijven werken tijdens korte pieken.
- Mollie PHP SDK bijgewerkt van v3.9.0 naar v3.13.1.

## [33.74.0] - 2026-07-21

### Added

- Na een nieuwe IVA-upload ontvangen alle bevoegde IVA-goedkeurders een e-mail met een directe, beveiligde reviewlink om het certificaat te bekijken en goed te keuren. Gedeelde e-mailadressen krijgen één melding. (feedback #8626)

## [33.73.8] - 2026-07-21

### Fixed

- Statusbadges bij de vrijwilligersplicht, zoals **Op weg** en **Nog te plannen**, blijven ook naast langere toelichtingen op één regel staan.

## [33.73.7] - 2026-07-21

### Changed

- De vrijwilligersplicht toont de vriendelijke status **Nog te plannen** in amber, met een uitnodigende tekst om de resterende inschrijftaken te kiezen, in plaats van de rode status **Risico**.

## [33.73.6] - 2026-07-21

### Fixed

- De waarschuwing over een ontbrekende of verlopen VOG verschijnt op de vrijwilligerspagina alleen wanneer er in de getoonde kalender daadwerkelijk inschrijftaken met een VOG-vereiste worden verborgen.

## [33.73.5] - 2026-07-21

### Fixed

- De knop **Toch aanmelden** schrijft een vrijwilliger nu daadwerkelijk in wanneer de gekozen inschrijftaak met een bestaande aanmelding overlapt; eventuele vervolgproblemen worden zichtbaar gemeld.

## [33.73.4] - 2026-07-21

### Fixed

- De voortgang van de vrijwilligersplicht toont direct het nieuwe aantal ingeplande inschrijftaken na aanmelden, afmelden of verwijderen door een beheerder, ook wanneer een persistente objectcache actief is. (feedback #8627)

## [33.73.3] - 2026-07-21

### Fixed

- Horizontaal scrollbare tabellen blokkeren op mobiel niet langer het verticaal scrollen van de pagina. (feedback #6584)

## [33.73.2] - 2026-07-21

### Fixed

- Pagineren in de relatieslijst blijft nu op de gekozen pagina staan wanneer er filters actief zijn. (feedback #8281)

## [33.73.1] - 2026-07-21

### Fixed

- De actieve BC-lidfilter toont het label nog maar één keer in de filterchip.

## [33.73.0] - 2026-07-21

### Added

- De relatieslijst heeft naast de sponsorfilter nu een aparte filter voor actieve BC-leden. De selectie blijft in de URL staan en wordt ook toegepast op CSV-exports.

## [33.72.2] - 2026-07-21

### Fixed

- Het datumveld van een losse inschrijftaak beperkt het jaartal nu tot vier cijfers, ook in Chrome en Edge op Windows.

## [33.72.1] - 2026-07-21

### Fixed

- Aangemaakte, gewijzigde, geannuleerde en verwijderde inschrijftaken verschijnen nu direct correct in alle beheerderskalenders, inclusief eerder gebruikte taakfilters.

## [33.72.0] - 2026-07-21

### Added

- Vrijwilligersbeheerders kunnen vanuit een kalenderdag de volledige dagplanning naar een andere datum kopiëren. Tijden, capaciteit, IVA-uitzonderingen en notities blijven behouden; aanmeldingen en statussen worden bewust niet meegenomen en bestaande doelregels worden veilig overgeslagen.

## [33.71.0] - 2026-07-21

### Added

- Bij het oplossen van feedback is nu een Nederlandse uitleg verplicht. Deze uitleg wordt opgeslagen, door de feedbackagent en WP-CLI ondersteund en als uitgelicht onderdeel in de bevestigingsmail aan de indiener getoond.

## [33.70.1] - 2026-07-21

### Fixed

- Het WP-CLI-subcommando voor feedbackstatussen is expliciet geregistreerd als `set-status`, overeenkomstig de documentatie en voorbeelden.

## [33.70.0] - 2026-07-21

### Added

- Feedbackstatussen kunnen veilig via WP-CLI worden gewijzigd met `wp rondo feedback set-status <id> <status>`. De opdracht gebruikt dezelfde statusovergangen, oplostijd en eenmalige e-mailnotificatie als de REST API.

## [33.69.0] - 2026-07-21

### Added

- De indiener van feedback ontvangt een eenmalige, opgemaakte e-mail met een link naar het feedbackitem zodra de status naar **Opgelost** verandert. Gezinsaccounts gebruiken daarbij het echte contactadres in plaats van een technisch WordPress-adres.

## [33.68.10] - 2026-07-21

### Fixed

- Bij het maken of bewerken van een losse inschrijftaak hoeft de datum nog maar één keer te worden ingevuld. Begin- en eindtijd gebruiken automatisch dezelfde datum en de eindtijd moet na de begintijd liggen.

## [33.68.9] - 2026-07-21

### Removed

- Kalenderdeelnemers worden niet langer automatisch aan personen gekoppeld. De matcher, cache-invalidatie bij persoonswijzigingen, uitgestelde hermatching en het bijbehorende WP-CLI-commando zijn verwijderd om onnodige databasequeries en cronwerk te stoppen.

## [33.68.8] - 2026-07-21

### Changed

- Kalenderkoppelingen worden alleen opnieuw gematcht wanneer een vast e-mailadres van een persoon wijzigt. Wijzigingen uit dezelfde importsessie worden per eigenaar samengevoegd tot één uitgestelde cronjob.
- Verwachte REST-responses voor authenticatie, autorisatie, overlapwaarschuwingen en paginering worden niet langer als applicatiefout naar `debug.log` geschreven.

### Fixed

- Lettermint-mails zonder expliciete `Content-Type`-header gebruiken nu betrouwbaar `text/plain`, zodat onder meer standaard WordPress-mails niet meer worden geweigerd vanwege lege `metadata.content_type`.

## [33.68.7] - 2026-07-20

### Fixed

- Personen kunnen niet meer naar de prullenbak worden verplaatst of definitief worden verwijderd zolang hun profiel nog een actieve relatie met een andere persoon bevat. De verwijdermelding noemt de gekoppelde personen, zodat de relatie eerst kan worden gecorrigeerd of verwijderd.

## [33.68.6] - 2026-07-20

### Fixed

- **Datakwaliteit** onder Vrijwilligers meldt alleen nog spelende leden waarbij Sportlink wel een spelactiviteit maar geen leeftijdsgroep bevat; niet-spelende ouders, sponsorcontacten en andere contacten worden niet langer ten onrechte als probleem geteld.
- Ex-leden worden nog steeds buiten de vrijwilligersdoelgroep gehouden, maar staan niet langer als datakwaliteitsprobleem op het dashboard.

## [33.68.5] - 2026-07-20

### Changed

- Een oud-lid met een actueel kind bij de club wordt op het persoonsprofiel nu herkenbaar getoond als **Oud-lid · ouder/verzorger**. De historische lidmaatschapsgegevens blijven alleen-lezen, terwijl de actuele oudercontactgegevens via Sportlink worden bijgehouden.

### Fixed

- De oudersync kan actuele contact- en adresgegevens van een oud-lid dat ook ouder/verzorger is verversen zonder diens naam, KNVB-ID of lidmaatschapshistorie te overschrijven.

## [33.68.4] - 2026-07-20

### Fixed

- De Sportlink-sync kan een terugkerende ouder nu ook op e-mailadres in de WordPress-prullenbak vinden, zodat het bestaande ouderrecord wordt hersteld in plaats van een sibling te hergebruiken of een duplicaat aan te maken.

## [33.68.3] - 2026-07-20

### Changed

- De catalogus met soorten inschrijftaken opent op **Vrijwilligers → Inschrijftaken** voortaan via de knop **Inschrijftaken** naast **Sjablonen**, in plaats van als vast blok onder de kalender.
- Diensten van een aangeklikte kalenderdag openen op de beheerpagina voortaan in een popover bij de gekozen datum.

## [33.68.2] - 2026-07-20

### Changed

- De namen in **Recente aanmeldingen** onder **Vrijwilligers → Inschrijftaken** linken nu rechtstreeks naar het bijbehorende ledenprofiel.

## [33.68.1] - 2026-07-20

### Fixed

- De knop **Wijzigen** onder **Beheer → Gebruikers** opent de accountkoppeling nu direct in een zichtbare modal, ook wanneer de gebruikerstabel langer is dan het scherm.

## [33.68.0] - 2026-07-20

### Changed

- Het blok onderaan **Vrijwilligers → Inschrijftaken** toont niet langer de laatst aangemaakte diensten, maar maximaal 50 diensten met de recentste actuele aanmeldingen. Per dienst staan de ingeschreven namen en het tijdstip van de laatste aanmelding; de dienstnaam opent direct de diensteditor.

## [33.67.0] - 2026-07-20

### Added

- Ledenprofielen tonen alle komende inschrijftaken en de twee meest recente verstreken inschrijftaken van die persoon, inclusief datum, tijd en status.
- Het nieuwe persoonsendpoint `GET /rondo/v1/people/{person_id}/shifts` levert dit beperkte overzicht met dezelfde toegangscontrole als het ledenprofiel en zonder persoonsgegevens van mede-vrijwilligers.

## [33.66.0] - 2026-07-20

### Added

- Ouders en verzorgers die nog niet als eigen persoon uit Sportlink zijn gesynchroniseerd, kunnen Rondo tijdelijk via het account van hun jeugdlid gebruiken. Rondo vraagt hun naam, toont direct de gezinsplicht en informeert de ledenadministratie.
- Beheerders kunnen onder **Beheer → Gebruikers** de persoonskoppeling van een account wijzigen zodra de ouder uit Sportlink is gesynchroniseerd.

### Changed

- Bij het wijzigen van een accountkoppeling verhuizen de via dat account gemaakte inschrijvingen en de VOG/IVA-gegevens van het kind naar de ouder. Afwijkende bestaande certificaatgegevens op de ouder blokkeren de verhuizing om overschrijven te voorkomen.
- Persoonlijke en beheerweergaven van inschrijftaken tonen tijdens de tijdelijke koppeling de opgegeven naam van de ouder/verzorger.

## [33.65.0] - 2026-07-20

### Added

- Het vrijwilligersdashboard toont hoeveel Rondo-gebruikersaccounts aan een persoon zijn gekoppeld.

## [33.64.2] - 2026-07-20

### Fixed

- De voortgangskaart op de persoonlijke vrijwilligerspagina trekt reeds ingeplande inschrijftaken nu af van het aantal dat nog moet worden ingepland. Wanneer de volledige plicht al is ingepland, bevestigt de kaart dat expliciet in plaats van ten onrechte om extra inschrijftaken te vragen.

## [33.64.1] - 2026-07-19

### Fixed

- Vrijwilligersbeheerders (rol met `vrijwilligers`-capability, zonder de generieke `edit_posts`) kunnen nu sjablonen uitrollen en opnieuw uitrollen. De REST-endpoints `POST /rondo/v1/shift-templates/expand` en `.../{id}/rerun` controleerden op `edit_posts` — die capability wordt bij niet-admin Rondo-rollen juist verwijderd — en checken nu op `manage_options` of `vrijwilligers`, gelijk aan de overige vrijwilligers-endpoints.

## [33.64.0] - 2026-07-19

### Added

- Sjablonen kunnen per stuk opnieuw worden uitgerold ("Opnieuw uitrollen" op het sjabloonscherm): nog niet aangepaste, toekomstige inschrijftaken worden verwijderd en opnieuw aangemaakt met de huidige sjablooninstellingen. Handmatig aangepaste inschrijftaken, inschrijftaken met aanmeldingen en geannuleerde inschrijftaken blijven ongewijzigd.
- Het inschrijftaakscherm toont nu of een taak van een sjabloon komt en of hij is losgekoppeld door een handmatige aanpassing.

### Changed

- Een uitgerolde inschrijftaak wordt automatisch losgekoppeld van zijn sjabloon zodra je hem handmatig bewerkt. De koppeling (herkomst) blijft zichtbaar, maar opnieuw uitrollen laat de taak voortaan met rust.

### Fixed

- Het bewerken (of opnieuw opslaan) van een sjabloon-inschrijftaak leverde geen dubbele inschrijftaak meer op bij de volgende nachtelijke uitrol: de idempotentiecheck herkent nu zowel de `Y-m-d H:i`- als de `Y-m-d H:i:s`-notatie van de starttijd.

## [33.63.6] - 2026-07-17

### Changed

- Inschrijftaakkaarten op de persoonlijke vrijwilligerspagina tonen geen diensttype-kleurbalk meer; de kleurcodering blijft beschikbaar in het beheeroverzicht.

## [33.63.5] - 2026-07-17

### Fixed

- Kalenderbijlagen bij bevestigingsmails bewaren de geplande Nederlandse aanvangs- en eindtijd met expliciete `Europe/Amsterdam`-tijdzone, zodat agenda-apps geen extra uur optellen.

## [33.63.4] - 2026-07-17

### Fixed

- Links in het informatieblok op de vrijwilligerspagina openen nu in een nieuw tabblad.

## [33.63.3] - 2026-07-17

### Changed

- De instelling voor de e-mail na IVA-goedkeuring staat nu logisch gegroepeerd onder **Beheer → E-mails → IVA-goedkeuring** in plaats van bij de algemene clubconfiguratie.

## [33.63.2] - 2026-07-17

### Fixed

- Datums in bevestigings-, herinnerings- en annuleringsmails voor inschrijftaken worden altijd met Nederlandse dag- en maandnamen weergegeven, onafhankelijk van de WordPress-locale.

## [33.63.1] - 2026-07-17

### Fixed

- De kalenderpopover voor inschrijftaken gebruikt de beschikbare ruimte beter, zodat datum- en bezettingsteksten niet onnodig smal worden weergegeven.

## [33.63.0] - 2026-07-17

### Added

- Leden ontvangen tien minuten na hun eerste aanmelding één gecombineerde bevestigingsmail voor alle nieuw geplande inschrijftaken, inclusief een `.ics`-bestand om ze direct aan hun agenda toe te voegen.

## [33.62.2] - 2026-07-17

### Fixed

- De vrijstellingsmelding op `/vrijwillig` noemt een actieve vrijwilligersrol niet langer ten onrechte altijd een commissierol.

## [33.62.1] - 2026-07-17

### Fixed

- Vrijwilligers kunnen zich op `/vrijwillig` aanmelden voor twee aansluitende inschrijftaken waarvan de eind- en starttijd in dezelfde minuut vallen.

## [33.62.0] - 2026-07-15

### Added

- Beheerders kunnen het onderwerp en de berichttekst van de e-mail na IVA-goedkeuring aanpassen via de clubinstellingen.

## [33.61.0] - 2026-07-15

### Added

- Leden ontvangen na goedkeuring van een geldig IVA-certificaat een e-mail met een directe link naar de beschikbare inschrijftaken.

## [33.60.5] - 2026-07-15

### Changed

- De interne WordPress-verwijzing is verwijderd uit de uitleg op het IVA-beheerscherm.

## [33.60.4] - 2026-07-15

### Fixed

- IVA-certificaten worden vanuit het beheer- en profielscherm geauthenticeerd opgehaald, zodat **Bekijk** niet meer eindigt in een `rest_forbidden`-fout.

## [33.60.3] - 2026-07-15

### Changed

- Op `/vrijwillig` verschijnen de inschrijftaken van een gekozen kalenderdatum nu in een popover bij die datum, zodat naar beneden scrollen niet meer nodig is.

## [33.60.2] - 2026-07-14

### Fixed

- Lokale `graphify-out/`-artefacten worden genegeerd door Git en uitgesloten van productiedeploys; Graphify blijft verwijderd uit het project.

## [33.60.1] - 2026-07-14

### Fixed

- Op het beheerscherm van een inschrijftaak worden aangemelde vrijwilligers met hun naam getoond in plaats van alleen als `Persoon {id}`.

## [33.60.0] - 2026-07-14

### Changed

- Op het vrijwilligersdashboard zijn de statistieken voor gezinnen en spelers vervangen door het totale aantal plekken in inschrijftaken en het aantal plekken waarvoor al een vrijwilliger is ingeroosterd.

## [33.59.3] - 2026-07-14

### Changed

- Op **Vrijwilligers → Inschrijftaken** staat het bezettingsoverzicht nu vóór de catalogus; recente inschrijftaken blijven onderaan.
- De gebruikersgerichte termen **Diensttypes**, **Diensten** en **Shifts** zijn binnen de vrijwilligersfunctionaliteit vervangen door **Inschrijftaken**; technische routes en datasleutels blijven ongewijzigd.

## [33.59.2] - 2026-07-14

### Changed

- Ook het bezettingsoverzicht voor leden op **Vrijwillig** toont nu de huidige en de komende vijf kalendermaanden.

## [33.59.1] - 2026-07-14

### Changed

- Het bezettingsoverzicht op **Vrijwilligers → Diensten** toont nu de huidige en de komende vijf kalendermaanden.

## [33.59.0] - 2026-07-14

### Added

- De knop **Uitrollen** bij vrijwilligerssjablonen vraagt nu om een einddatum en maakt diensten aan tot en met die gekozen datum.

## [33.58.2] - 2026-07-13

### Fixed

- Na het wijzigen van de sponsorrol wordt de persoonspagina volledig ververst, zodat alle rol-afhankelijke velden en rechten direct de nieuwe situatie tonen.

## [33.58.1] - 2026-07-13

### Fixed

- Het veld **Bedrijfsnaam** op de persoonspagina wordt alleen getoond bij een actieve sponsorrol, onafhankelijk van het persoonstype.

## [33.58.0] - 2026-07-13

### Added

- Personen kunnen nu tegelijk lid of contact én sponsor zijn via de onafhankelijke sponsorrol `is_sponsor`.
- De personenlijst heeft een apart sponsorfilter en toont **+ sponsor** naast het bestaande persoonstype.

### Changed

- `person_type` kent alleen nog `member` en `contact`; sponsorstatus en pasvariant staan daar los van.
- Een actieve sponsorrol krijgt voorrang bij de digitale pas en valt na beëindiging terug op een eventuele ledenpas.
- Sponsorbeheerders kunnen op dubbelrolrecords uitsluitend sponsorvelden wijzigen en kunnen het onderliggende lid niet verwijderen.

## [33.57.1] - 2026-07-13

### Fixed

- De velden **Persoonstype** en **Pasvariant** op de sponsorpagina hebben nu consistente horizontale en verticale tussenruimte.

## [33.57.0] - 2026-07-13

### Added

- Per diensttype zijn het onderwerp en de berichttekst van beide annuleringsmails instelbaar: minimaal 48 uur vooraf en binnen 48 uur. De bestaande standaardteksten blijven actief als terugval en ondersteunen dezelfde persoonlijke variabelen als de herinneringsmails.

## [33.56.0] - 2026-07-13

### Added

- Vrijwilligerscoördinatoren kunnen een bezette dienst gecontroleerd annuleren. Alle aangemelde vrijwilligers ontvangen automatisch een persoonlijke e-mail met de dienstgegevens en een optionele reden.
- Annuleringen binnen 48 uur voor aanvang tellen automatisch mee voor de vrijwilligersplicht; eerdere annuleringen niet. Geannuleerde diensten en hun aanmeldingen blijven als auditbare historie bewaard.

### Changed

- Diensten met aanmeldingen kunnen niet meer definitief worden verwijderd of rechtstreeks op **Geannuleerd** worden gezet. De ledenweergave toont geannuleerde diensten onder **Historie** met de melding of de dienst meetelt.

## [33.55.0] - 2026-07-13

### Added

- Beheerders kunnen onder **Instellingen → Club → Huisstijl** een apart Businessclub-logo uploaden voor Businessclub AWC-passen. Zonder instelling blijft het meegeleverde Businessclub-logo actief.

## [33.54.0] - 2026-07-13

### Added

- Bij het toevoegen van een sponsor is de pasvariant voortaan verplicht: **Businessclub AWC** gebruikt de witte Businessclub-pas met het Businessclub-logo, terwijl **AWC Sponsor** een witte pas met titel **AWC Sponsor** en het gewone AWC-logo krijgt. De keuze blijft wijzigbaar op de persoonspagina.

## [33.53.3] - 2026-07-13

### Changed

- Apple Wallet- en Google Wallet-passen voor sponsoren gebruiken voortaan het eigen Businessclub AWC-logo.

## [33.53.2] - 2026-07-13

### Changed

- De lidpasscanner toont bij een gescande sponsorpas **Bedrijf** met de bedrijfsnaam in plaats van een KNVB ID.

## [33.53.1] - 2026-07-13

### Changed

- Sponsorpassen tonen bovenaan **Businessclub AWC** en vervangen de velden Teams en Functies door **Bedrijf** met de bedrijfsnaam.

## [33.53.0] - 2026-07-13

### Added

- Businessclubleden en sponsoren kunnen als persoonstype **Sponsor** worden toegevoegd, beheerd en gefilterd. De ingebouwde rol **Rondo Sponsorbeheerder** mag uitsluitend sponsorrecords toevoegen, aanpassen en verwijderen.
- Sponsors krijgen automatisch een digitale toegangspas. De Apple Wallet- en Google Wallet-passen hebben een witte achtergrond en tonen **Sponsor** als pastype.

## [33.52.0] - 2026-07-13

### Added

- Beheerders kunnen onder **Instellingen → Club** een clubspecifiek informatieblok met links en opmaak instellen. Het blok verschijnt direct onder de introductie op `/vrijwillig` en blijft verborgen wanneer het veld leeg is.

## [33.51.1] - 2026-07-13

### Fixed

- Het totaal op `/vrijwilligers` telt nu de werkelijk vereiste diensten per plichteenheid op. Gezinnen met meerdere jeugdleden tellen daardoor volgens de bestaande gezinskorting mee voor meer dan twee diensten, in plaats van slechts als één eenheid te worden getoond.

## [33.51.0] - 2026-07-12

### Added

- Wie via `/activeren` een e-mailadres indient waarvoor alle accounts al bestaan, ontvangt voortaan een eenmalige Magic Login-link. Gedeelde gezinsadressen krijgen één e-mail met een herkenbare, benoemde link per account.

### Changed

- De neutrale bevestiging op `/activeren` vermeldt dat de e-mail zowel een activatie- als directe inloglink kan bevatten, zonder prijs te geven of het adres bekend is.

## [33.50.0] - 2026-07-12

### Added

- De openbare accountactivatiepagina heeft een eigen Open Graph-afbeelding van 1200×630 pixels en bijpassende Open Graph- en Twitter Card-metadata voor herkenbare previews bij het delen van `/activeren`.

## [33.49.0] - 2026-07-12

### Added

- Een gedeelde bezettingskalender op `/vrijwilligers/diensten` en `/vrijwillig` toont de komende drie kalendermaanden per datum: groen wanneer alle diensten gevuld zijn en rood wanneer nog plekken openstaan. Beide weergaven ondersteunen een deelbaar diensttypefilter en tonen details na het kiezen van een datum.
- Het beveiligde endpoint `GET /rondo/v1/shifts/calendar` levert geaggregeerde bezetting voor vrijwilligerscoördinatoren en een persoonsgebonden, privacyveilige aanmeldweergave voor leden.

### Changed

- De beschikbare-dienstenlijst op `/vrijwillig` is vervangen door de kalender; de persoonlijke lijst onder “Mijn diensten” blijft behouden.
- Terugkerende dienstsjablonen worden 93 dagen vooruit uitgerold, zodat iedere periode van drie kalendermaanden volledig gevuld kan worden.

### Fixed

- Rechtstreekse aanmeldverzoeken respecteren nu ook de status als actief lid en de vereiste vrijwilligerspool, naast de bestaande VOG- en IVA-controles.

## [33.48.6] - 2026-07-12

### Fixed

- Force fresh Memcached reads for volunteer-shift locks and assignees, so concurrent requests cannot retain stale per-request cache values.

## [33.48.5] - 2026-07-12

### Fixed

- Refresh the per-request WordPress caches while waiting for a volunteer-shift write lock, preventing stale lock and assignee values when Memcached is active.

## [33.48.4] - 2026-07-12

### Fixed
- Gelijktijdige aanmeldingen, afmeldingen en beheer-verwijderingen voor dezelfde vrijwilligersdienst worden per dienst geserialiseerd met een korte WordPress-option-lock. Daardoor kunnen parallelle wijzigingen aan de `assigned_persons`-lijst elkaar niet meer overschrijven.

## [33.48.3] - 2026-07-12

### Added
- Herbruikbare, strikt demo-only loadtesttooling voor de vrijwilligersreis. De fixturetool maakt en verwijdert gemarkeerde synthetische vrijwilligers, accounts en diensten; de k6-test meet unieke logins, vrijwilligerslijsten en gelijktijdige inschrijvingen met een afzonderlijke data-integriteitscontrole.

## [33.48.2] - 2026-07-12

### Changed
- De vrijstellingsmelding op `/vrijwillig` legt voor actieve commissieleden duidelijker uit waarom zij geen diensten hoeven in te plannen en dat zij wel mogen meedoen.

## [33.48.1] - 2026-07-12

### Removed
- De lokale Graphify-integratie, inclusief de verplichte agentinstructies, Claude-hook en deployconfiguratie. De verouderde kennisgraph indexeerde voornamelijk dependencies en gegenereerde bestanden en vertraagde daardoor ontwikkelwerk zonder bruikbare architectuurinformatie te leveren.

## [33.48.0] - 2026-07-12

### Added
- Op `/vrijwillig` kunnen beschikbare en eigen diensten worden gefilterd op diensttype. De keuze staat in de URL als `?diensttype=<id>`, zodat een gefilterd overzicht direct gedeeld kan worden.

## [33.47.3] - 2026-07-12

### Changed
- De bevestiging na een activatieaanvraag noemt `ledenadministratie@svawc.nl` als afzender en toont de hulptekst in een beter leesbare kleur.

### Fixed
- Accountactivatiemails worden verzonden namens `ledenadministratie@svawc.nl` in plaats van de algemene `noreply@`-afzender.

## [33.47.2] - 2026-07-12

### Changed
- De uitleg en formulieropmaak op `/activeren` zijn verduidelijkt: leden herkennen welk e-mailadres ze moeten gebruiken, en het veldlabel en de activatieknop hebben meer nadruk en ruimte.

### Fixed
- De browservalidatie van het e-mailadres op `/activeren` toont Nederlandse meldingen voor een leeg of ongeldig adres.

## [33.47.1] - 2026-07-11

### Fixed
- De horizontale scrollbar van de brede relatieslijst blijft onder in het venster bereikbaar zolang de gewone scrollbar nog buiten beeld staat. Gebruikers hoeven daardoor niet meer eerst langs alle 100 relaties naar beneden te scrollen om kolommen aan de rechterkant te bekijken. (feedback #6473)

## [33.47.0] - 2026-07-11

### Added
- Diensttypen hebben aanpasbare onderwerpen en teksten voor herinneringsmails en enquêtemails, plus een Google Forms-link. Aangemelde vrijwilligers ontvangen automatisch en eenmalig een herinnering 2 weken, 1 week en 2 dagen voor de dienst en, als een enquêtelink is ingesteld, één dag na afloop een enquête. De mails ondersteunen variabelen voor naam, dienst, datum, tijden en medevrijwilligers.
- Vrijwilligersbeheerders kunnen via het dienstbeheer altijd een deelnemer afmelden. Dit recht volgt de bestaande capability `vrijwilligers`, die per rol instelbaar is in de capabilitymatrix.

### Changed
- Leden kunnen zichzelf tot 3 weken vóór een dienst afmelden. Binnen die grens kan dat alleen nog gedurende 30 minuten na de eigen aanmelding om een foutklik te herstellen; daarna verwijst de interface naar de vrijwilligerscoördinator. Bij aanmelden binnen 3 weken verschijnt vooraf een duidelijke waarschuwing.

## [33.46.2] - 2026-07-11

### Changed
- De PWA-installatiecache bevat geen dubbele iconen of offlinepagina meer en laadt alleen de Latijnse Montserrat-fontbestanden vooraf. Andere schriftsets blijven op aanvraag beschikbaar en worden na gebruik gecachet.

## [33.46.1] - 2026-07-11

### Changed
- De PWA precachet bij installatie alleen nog de app-shell; zware paginascripts worden pas bij het eerste bezoek gedownload en daarna langdurig gecachet. Dit verlaagt de gelijktijdige downloadpiek bij nieuwe gebruikers aanzienlijk.
- Rondo start de dashboard-API alleen vervroegd op de daadwerkelijke dashboardroute en controleert nieuwe versies minder agressief en zonder overlappende verzoeken. Hierdoor veroorzaken directe links en terugkerende tabbladen minder onnodige WordPress REST-belasting.

## [33.46.0] - 2026-07-11

### Added
- Op **Mijn diensten** is de naam van iedere mede-vrijwilliger met een bekend mobiel nummer een WhatsApp-link, zodat mensen die samen een dienst uitvoeren rechtstreeks contact kunnen opnemen. De link wordt uitsluitend in de persoonlijke dienstenrespons gedeeld; beschikbare diensten blijven alleen namen tonen.

## [33.45.0] - 2026-07-11

### Added
- Leden zien bij beschikbare en eigen diensten de namen van de andere aangemelde vrijwilligers, zodat vooraf duidelijk is met wie zij de dienst uitvoeren. De leden-API deelt hiervoor alleen weergavenamen en blijft interne persoon-ID's en contactgegevens afschermen.

## [33.44.2] - 2026-07-11

### Changed
- Het hoofdmenu-item **Leden** heet voortaan **Relaties**, zodat het ook ouders en externe contacten omvat. De classificatiekolom op dit overzicht heet nu kortweg **Type**.

## [33.44.1] - 2026-07-10

### Changed
- De kolom **Type lid** op de personenlijst toont voortaan één duidelijke categorie: **Bondslid**, **Verenigingslid**, **Ouder** of **Contact**.

## [33.44.0] - 2026-07-10

### Added
- De overzichten **Tuchtzaken** en **Facturen** kunnen de huidige gefilterde selectie exporteren als een Excel-compatibel CSV-bestand. De export bevat ook relevante detailvelden die niet altijd als zichtbare kolom in het overzicht staan. (feedback #6857)

## [33.43.3] - 2026-07-10

### Added
- Op een commissiepagina opent **E-mail leden** een nieuw bericht in het standaard mailprogramma, gericht aan alle huidige commissieleden met een bekend e-mailadres. Dubbele adressen worden overgeslagen. (feedback #6861)

## [33.43.2] - 2026-07-10

### Fixed
- Factuurdetail en facturenoverzicht tonen bij een bedrijfscontact nu dezelfde primaire klantnaam als de PDF: de bedrijfsnaam. De persoonsnaam blijft zichtbaar als contactpersoon, zodat bijvoorbeeld **Businessclub AWC** niet meer als **Roel de Bruijn** in de administratie verschijnt.

## [33.43.1] - 2026-07-10

### Fixed
- Het formulier **Contact toevoegen** toont een ingevulde voornaam niet langer ten onrechte als foutmelding. Het veld Tussenvoegsel is voor handmatig aangemaakte contacten nu bewerkbaar in plaats van geblokkeerd door de Sportlink-regel voor leden.

## [33.43.0] - 2026-07-10

### Added
- Contacten kunnen nu een bedrijfsnaam hebben en mogen ook uitsluitend uit een bedrijfsnaam bestaan. Als geen persoonsnaam is ingevuld, gebruikt Rondo de bedrijfsnaam als weergavenaam in lijsten, zoekvelden, facturen, factuurmails en PDF's.

### Changed
- De CSV-export van personen bevat een aparte kolom Bedrijfsnaam. Op de persoonspagina kan de bedrijfsnaam van een contact worden bijgewerkt.

## [33.42.1] - 2026-07-10

### Changed
- De dialoog **Contact toevoegen** vermeldt nu duidelijk dat hij alleen voor externe contacten bedoeld is en dat leden en ouders/verzorgers uitsluitend via Sportlink worden toegevoegd en bijgewerkt. Bij het aanmaken kan het persoonstype daarom niet meer naar lid/ouder worden gewijzigd.

## [33.42.0] - 2026-07-10

### Added
- Externe verenigingscontacten kunnen als persoonstype **Contact** in hetzelfde adresboek als leden en ouders worden bijgehouden. De ledenlijst heeft hiervoor een knop "Contact toevoegen", een persoonstypefilter en herkenbare Contact-labels. Contacten gebruiken dezelfde adres-, relatie- en factuurgegevens als andere personen. (feedback #7921)

### Changed
- De Relaties-kaart blijft voor bevoegde gebruikers zichtbaar wanneer een persoon nog geen relaties heeft, zodat ook bij een nieuw contact direct de eerste relatie kan worden toegevoegd.

## [33.41.5] - 2026-07-10

### Fixed
- `/mijn-gegevens` gebruikt nu een eigen household-endpoint en toont altijd alleen de gekoppelde persoon en minderjarige kinderen. Beheerders zien op deze persoonlijke pagina niet langer het volledige ledenbestand.

## [33.41.4] - 2026-07-10

### Fixed
- De migratie van bestaande IVA-bestanden draait niet langer tijdens de bootstrap van iedere REST-aanvraag. Daardoor blijven de app-API en navigatie direct beschikbaar; de migratie wordt als gecontroleerde eenmalige beheeractie uitgevoerd.

## [33.41.3] - 2026-07-10

### Fixed
- De eenmalige migratie van bestaande IVA-certificaten gebruikt nu afzonderlijke, geïndexeerde WordPress-metaqueries. De eerdere gecombineerde OR-query kon op productie een timeout veroorzaken voordat de migratie begon.

## [33.41.2] - 2026-07-10

### Security
- Het deployscript sluit nu lokale `.env`-bestanden, agentconfiguratie, worktrees, tests en overige ontwikkelbestanden uit. Ook bij `--with-node-modules` wordt uitsluitend de benodigde dependency-map meegestuurd.

## [33.41.1] - 2026-07-10

### Security
- Alle Rondo-posttypes gebruiken nu eigen WordPress-capabilities. Gewone leden hebben geen generieke schrijf-, verwijder- of uploadrechten meer en kunnen daardoor geen facturen, tuchtzaken, kledingrecords of vrijwilligersconfiguratie via de standaard REST API lezen of vervalsen.
- Financiële overzichten, VOG-bulkacties, vrijwilligersdiagnostiek en zoeken op e-mailadres zijn afgeschermd op hun specifieke functierecht. Dashboardcaches zijn per gebruiker gescheiden en dienstreacties lekken geen persoon-ID's van andere vrijwilligers meer.
- IVA-certificaten worden buiten de publieke webmap opgeslagen en alleen via een geauthenticeerd endpoint aan het gekoppelde lid of een bevoegde functionaris geleverd. Bestaande certificaten worden eenmalig uit de mediabibliotheek gemigreerd.
- Axios, React Router, Vite, Guzzle, phpseclib, FPDI en overige kwetsbare indirecte dependencies zijn bijgewerkt naar gepatchte versies. `npm audit` en `composer audit` melden geen bekende kwetsbaarheden meer.

### Fixed
- De CRUD-tests beschrijven weer het huidige ledenmodel en de actuele rechten per posttype. De todo-fixture en ACF-locatieregel gebruiken nu `rondo_todo` en het huidige meervoudige `related_persons`-veld.
- Een gekoppeld ledenaccount kan zijn persoonskoppeling niet meer zelf verwijderen of verplaatsen; de provisioning-marker blijft behouden als bescherming tegen dubbele accounts.

## [33.41.0] - 2026-07-10

### Added
- **Facturen inplannen om automatisch te verzenden.** Je kunt een conceptfactuur nu een verzenddatum in de toekomst geven; de factuur blijft een concept en wordt op die dag automatisch verstuurd (met betaallink, PDF en e-mail, net als een handmatige verzending). Ideaal om bijvoorbeeld BSO-facturen in één keer aan te maken en elk op een eigen datum te laten uitgaan. (feedback #6632)
  - Stel de datum in via het veld "Automatisch verzenden op" in het factuurformulier, of via "Automatisch verzenden op" op de factuurpagina zelf (met een knop om de inplanning bij te werken of te annuleren).
  - Op het Facturen-overzicht kun je meerdere concepten selecteren en in één keer inplannen voor dezelfde datum ("Inplannen voor…" in de selectiebalk).
  - Ingeplande concepten krijgen een "Ingepland · {datum}"-label in het overzicht en op de factuurpagina. Handmatig "Verstuur nu" blijft altijd mogelijk en annuleert de inplanning.
  - Een dagelijkse achtergrondtaak verstuurt de ingeplande facturen; de verzending wordt toegeschreven aan degene die de factuur heeft ingepland.

### Added
- **Bestaande factuur kopiëren als nieuw concept.** Op het Facturen-overzicht staat nu bij elke factuur een kopieer-knop, en op de factuurpagina zelf een knop "Kopiëren naar nieuwe factuur". Je komt dan in het factuurformulier met alle gegevens al ingevuld — lid/klant, regels, bedragen, e-mailtekst en eigen velden — zodat je terugkerende facturen (bijvoorbeeld de maandelijkse BSO-facturen) niet opnieuw hoeft in te tikken. Er wordt een nieuw factuurnummer toegekend bij versturen en de vervaldatum wordt opnieuw gezet. Een gekopieerde contributiefactuur wordt als handmatige factuur aangemaakt, omdat contributiefacturen automatisch worden gegenereerd. (feedback #6631)

### Fixed
- **Creditfacturen kregen de tekst van een reguliere factuur in de e-mail.** Bij het aanmaken van een creditfactuur vulde het factuurformulier het e-mailtekstveld altijd met de reguliere-factuurtekst, ongeacht de factuursoort. Omdat de editor die tekst bij het laden opnieuw opmaakt, werd die reguliere tekst vervolgens als handmatige override meegestuurd en overschreef zo het ingestelde creditfactuur-template. Het formulier gebruikt nu de juiste standaardtekst per factuursoort (creditfactuur-template voor creditfacturen) en wisselt die correct om als je de factuursoort wijzigt. (feedback #6633)

### Changed
- De herinneringen voor overige facturen staan nu op een eigen tabblad "Overige herinneringen" onder Instellingen → Financieel, in plaats van onder het tabblad "Contributieherinneringen".

## [33.39.0] - 2026-07-10

### Fixed
- **Herinneringen voor niet-contributiefacturen spraken ten onrechte over contributie.** Bij een betalingsherinnering voor een handmatige factuur of een tuchtzaakfactuur werd de contributie-herinneringstekst gebruikt — inclusief verwijzingen naar "je contributie", "je betaalwijze kiezen" en "eventueel in termijnen", die op dat soort facturen niet van toepassing zijn. De verzender koos één vaste herinneringstekst voor álle factuursoorten. (feedback #6687)

### Added
- **Aparte herinneringstemplates voor overige facturen.** Onder Instellingen → Financieel → Factuurherinneringen staat nu een tweede blok "Herinneringen voor overige facturen". Contributiefacturen blijven de bestaande contributie-herinneringen gebruiken; handmatige facturen en tuchtzaakfacturen krijgen een neutrale herinnering zonder contributie- of termijncontext. De juiste template wordt automatisch gekozen op basis van het factuurtype. Beide herinneringen (eerste en tweede) hebben een eigen titel en zijn met een testmail te controleren.

### Added
- **Conceptfacturen in bulk verwijderen.** Op de Facturen-overzichtspagina kun je nu meerdere conceptfacturen aanvinken en in één keer verwijderen, naast de bestaande "verstuur alle"-actie. Er verschijnt een "Verwijder alle"-knop in de selectiebalk met een bevestiging vooraf; alleen conceptfacturen zijn selecteerbaar, dus verstuurde of betaalde facturen kunnen niet per ongeluk verwijderd worden.

## [33.37.0] - 2026-07-10

### Changed
- **De Kaderlijst is nu server-side afgeschermd.** De pagina haalde tot nu toe álle leden op en filterde in de browser, waardoor een coördinator via de Kaderlijst het hele ledenbestand kon inzien. Er is nu een eigen endpoint (`GET /rondo/v1/kaderlijst/people`) dat alleen kaderleden teruggeeft (mensen met een lopende functie in de werkhistorie) en alleen de velden die de lijst toont. De zichtbaarheid wordt op de server bepaald: beheerders zien alle kaderleden, een coördinator ziet de kaderleden van de teams die hij coördineert (bepaald op basis van de leeftijdsgroep van de huidige spelers in dat team), en een lid ziet alleen het eigen huishouden.

### Removed
- **`suppress_age_group` is volledig verwijderd.** Deze query-parameter was de laatste plek waar een gescopete account de leeftijdsgroep-afscherming kon omzeilen. De parameter, `AccessControl::can_suppress_age_group()`, de `$suppress_age_group_filter`-vlag en alle bijbehorende vertakkingen zijn weg; de Kaderlijst gebruikt nu het afgeschermde endpoint.
- De gedeelde Kaderlijst-snapshot (`rondo_kaderlijst_snapshot`, opgeslagen in de opties) is vervangen door een live, per-gebruiker afgeschermde query. Eén gedeelde snapshot is niet verenigbaar met per-gebruiker zichtbaarheid.

## [33.36.0] - 2026-07-10

### Added
- **Datakwaliteit: "actieve leden zonder e-mailadres".** De ledenadministratie ziet nu op het Vrijwilligers-dashboard hoeveel actieve leden geen geldig e-mailadres hebben (email_1 én email_2 leeg of ongeldig). Zij kunnen geen account activeren via `/activeren` tot iemand een adres verzamelt. Doorklikken toont de lijst met naam, KNVB-ID, leeftijdsgroep en adres, met KNVB-ID erbij zodat ze snel op te zoeken zijn. Deze categorie is afgeschermd op het `ledenadministratie`-recht (beheerders inbegrepen); de bestaande categorieën blijven zichtbaar voor alle goedgekeurde gebruikers.
- **CSV-export op elke Datakwaliteit-lijst.** De drill-downpagina's (wees-gezinnen, adres-overeenkomst, geen leeftijdsgroep, ex-leden, geen e-mailadres) hebben nu een "Exporteer CSV"-knop, zodat de lijst buiten Rondo nagebeld of afgewerkt kan worden.

## [33.35.0] - 2026-07-10

### Added
- **Financieel is nu gesplitst in lezen en bewerken.** Wie mee wil kijken met de contributie en de facturen hoeft daarvoor niet langer het recht te krijgen om facturen te versturen, te verwijderen of als betaald te markeren. Een nieuwe capability `financieel_read` geeft alleen inzage.
- Nieuwe rol **Rondo Financieel Lezen** — direct toe te kennen vanuit de gebruikerslijst. `financieel_read` is daarnaast aan te vinken in de rechtenmatrix onder Instellingen → Beheer.
- De gebruiker-endpoint geeft nu `can_edit_financieel` terug naast `can_access_financieel`, zodat de interface knoppen kan verbergen in plaats van ze te laten mislukken op een 403.

### Changed
- `financieel` impliceert `financieel_read`. Iedereen die vandaag financieel beheert, ziet en kan exact hetzelfde als voorheen; de rechten worden bij het laden van het thema eenmalig bijgewerkt.
- Leesrechten geven inzage in facturen, de contributiepagina, de FinanciënKaart op een persoonspagina en facturen in de zoekresultaten. Ze geven **geen** recht om personen te bewerken, en geen toegang tot Instellingen → Financieel.

## [33.34.1] - 2026-07-10

### Fixed
- **De penningmeester zag geen seizoenen en geen categorieën op de contributiepagina.** Het Financiën-menu is afgeschermd op de rol-rechten "financieel", maar de bijbehorende endpoints eisten beheerdersrechten (`manage_options`). Wie financieel beheert zonder beheerder te zijn, kreeg dus een leeg scherm. Alle contributie- en factuur-endpoints luisteren nu naar hetzelfde recht als het menu.
- `/rondo/v1/werkfuncties/available` — nodig om categorieën aan functies te koppelen — is nu ook bereikbaar voor financieel beheerders.

### Changed
- `Invoices::check_financieel_permission()` was een woordelijke kopie van de methode in `Base` en is verwijderd.

## [33.34.0] - 2026-07-10

### Added
- **"Mijn gegevens" voor leden.** Een nieuw scherm waar je je eigen gegevens ziet en die van je kinderen onder de 18, precies zoals ze bij de club bekend staan. Alleen-lezen; kloppen ze niet, dan geef je het door aan de ledenadministratie.

### Fixed
- **Coördinatoren kwamen op een dashboard zonder menu.** "Kader" werd op twee plekken los van elkaar bepaald: de router telde poule- en coördinatorrollen mee, de zijbalk niet. Wie zo'n rol had, belandde op het dashboard terwijl er geen enkel menu-item naartoe wees. Beide lezen nu hetzelfde `is_kader`-veld, dat de server bepaalt.

## [33.33.0] - 2026-07-10

### Added
- **Leden kunnen zelf een account aanmaken op `/activeren`.** Je vult je e-mailadres in, wij sturen een link naar het adres dat bij de club bekend is. Staan er meerdere leden op dat adres, dan kies je wie je bent. Daarna stel je meteen een wachtwoord in — er komt geen tweede mail aan te pas.
- `PublicPageChrome` — de gedeelde HTML-schil van `/betaling` en `/activeren`, zodat de twee pagina's niet uit elkaar lopen.
- `ActivationServiceTest` — 20 tests, met nadruk op misbruik: een link van het ene adres kan geen lid op een ander adres activeren, is eenmalig, en werkt niet na afloop.

### Security
- De pagina antwoordt **precies hetzelfde** of het e-mailadres nu bekend is of niet. Anders zou het een opzoekregister van clubleden worden.
- Activatie geeft nooit rechtstreeks toegang: de link gaat altijd naar het adres dat al bij de club bekend staat. Wie een adres gokt, leert niets en ontvangt niets.
- Van de token wordt alleen de SHA-256 bewaard, en hij wordt na gebruik direct ongeldig.
- Snelheidsbegrenzing: 3 aanvragen per e-mailadres en 10 per IP-adres per uur.

## [33.32.0] - 2026-07-10

### Added
- **Inloggen met je KNVB-ID of je eigen e-mailadres.** Leden hoeven de door Rondo aangemaakte gebruikersnaam niet te kennen. Voor het tweede lid van een gezin is dit de enige manier om binnen te komen: het gedeelde adres hoort bij het account van de eerste.
- `LoginResolverTest` — 10 tests, waaronder de gedeelde gezinsbrievenbus.

### Security
- Een gedeeld e-mailadres logt nooit in op het verkeerde account. Hoort het adres bij niemands WordPress-account, dan is het dubbelzinnig en weigert het systeem te gokken — die leden gebruiken hun KNVB-ID.

## [33.31.0] - 2026-07-09

### Added
- **Gezinnen kunnen één e-mailadres delen.** Wie als tweede op een adres een account krijgt, krijgt een onbezorgbaar WordPress-adres (`person-{id}@members.rondo.invalid`); het echte adres staat in `rondo_contact_email`. Voorheen weigerde het systeem zo iemand met "Dit e-mailadres is al in gebruik".
- **`ContactEmailRouter`** stuurt alle post die naar zo'n plaatsvervangend adres gaat door naar het echte adres — inclusief de wachtwoord-herstelmail van WordPress zelf. Zonder dit zou een tweede gezinslid nooit meer kunnen inloggen.
- `UserProvisioningEmailTest` — 12 tests, waaronder de wachtwoord-herstelmail naar de gezinsbrievenbus.

### Changed
- **Ouders zijn nu te vinden in de accountkiezer.** De eis van een KNVB-ID verborg 269 actieve mensen — precies de ouders die de ouderplicht dragen en géén Sportlink-lid zijn. Een geldig e-mailadres is voortaan de enige eis.
- Bestaat er al een account dat naar de persoon verwijst, maar ontbreekt de terugverwijzing, dan wordt dat account overgenomen in plaats van een tweede aangemaakt.

## [33.30.0] - 2026-07-09

### Added
- **Leden zien hun eigen gegevens en die van hun minderjarige kinderen.** `AccessControl::can_view_person()` is nu de enige plek waar zichtbaarheid van personen wordt bepaald: beheerders zien iedereen, coördinatoren hun eigen leeftijdsgroepen, gewone leden alleen zichzelf en hun kinderen onder de 18. Leden lezen een uitgeklede set velden — betaalblokkade, wacht-op-overschrijving en freescout-id blijven verborgen, en een later toegevoegd ACF-veld is standaard privé.
- `PersonVisibilityTest` — 18 tests, inclusief de REST-collectie, de losse persoon en de veldafscherming.

### Fixed
- **Beveiliging: notities en activiteiten van elk lid waren leesbaar voor elke ingelogde gebruiker.** `user_can_access_post()` gaf voor personen altijd `true` terug, waardoor `/people/{id}/notes`, `/activities` en `/timeline` niet werkelijk afgeschermd waren. Deze routes volgen nu dezelfde zichtbaarheidsregel. Er stonden nog geen notities in het systeem, dus er is niets gelekt.

### Changed
- De leeftijdsgroep-afscherming stond op twee plekken los van elkaar geïmplementeerd (`filter_rest_query` en `apply_age_group_filter`). Beide gebruiken nu één gedeelde `person_scope()`.

## [33.29.1] - 2026-07-09

### Fixed
- **Een dienst telde voor twee plichten tegelijk.** Wie zowel een eigen dienstplicht als een gezinsplicht heeft, kreeg elke dienst bij beide plichten bijgeschreven — 3 diensten voldeden zo aan een plicht van 2 + 3. Een dienst telt nu voor precies één plicht: eerst de eigen dienstplicht, daarna de gezinsplicht. Spelers zonder kinderen houden al hun diensten op hun eigen plicht staan, zodat extra werk niet verdwijnt uit de clubtotalen. Een no-show telt één keer, bij de eigen plicht.

### Added
- `VolunteerShiftAttributionTest` — 8 tests op de toerekening van diensten aan plichten.

## [33.29.0] - 2026-07-09

### Fixed
- **Spelende ouders zagen hun gezinsplicht niet op /vrijwillig.** Wie zelf O17+ speelt én een kind onder 17 heeft, kreeg alleen de eigen spelersplicht te zien, terwijl het vrijwilligersdashboard de gezinsplicht apart meetelde. Beide plichten gelden — ze worden nu allebei getoond, met de eigen dienstplicht eerst.

### Changed
- **Meedoen mag ook zonder dienstplicht.** Wie niet onder de vrijwilligersplicht valt — een sponsor, een grootouder, een ouder van wie de kinderen zijn doorgestroomd — kreeg een leeg scherm met "Je valt niet onder de vrijwilligersplicht-doelgroep". Iedereen die actief lid is kan zich nu gewoon aanmelden voor diensten; alleen oud-leden worden geweigerd.

### Added
- Documentatie van het vrijwilligersplicht-systeem (`features/vrijwilligersplicht`) en van de leeftijdsgroep-afscherming (`features/access-control`).
- `VolunteerObligationUnitsTest` — 10 tests op de plicht-afleiding, inclusief de cumulatieve plicht van een spelende ouder.

## [33.28.3] - 2026-07-09

### Fixed
- **De PHP-testsuite draait weer.** `codeception.yml` verwees nog naar het oude thema `stadion` en `composer test` riep de suite aan met de verkeerde hoofdletters. `AgeGroupAccessTest` is bijgewerkt naar de huidige "niet-beheerders zien niemand"-semantiek en dekt nu ook de `suppress_age_group`-fix uit 33.28.2 (18 tests groen).

### Changed
- Documentatie toegevoegd over het draaien van de testsuite, inclusief de waarschuwing dat 118 van de 153 tests verouderd zijn (geschreven voor het verwijderde goedkeuringssysteem).

## [33.28.2] - 2026-07-09

### Fixed
- **Beveiliging: `suppress_age_group` kon de leeftijdsgroep-afscherming volledig omzeilen.** Elke ingelogde gebruiker — ook een gewoon lid zonder rechten — kon met `?suppress_age_group=1` op `/wp/v2/people` alle persoonsrecords opvragen, inclusief e-mailadressen. De parameter wordt nu alleen nog gehonoreerd voor gebruikers met een expliciet ingestelde, niet-lege leeftijdsgroep-lijst (coördinatoren, waarvoor de Kaderlijst hem nodig heeft). Beheerders waren al onbeperkt; voor gebruikers die "niemand" mogen zien wordt de parameter genegeerd.

## [33.28.1] - 2026-07-09

### Fixed
- **Gebruikers met een extra rol komen weer op het dashboard uit.** Wie naast de standaardrol (Rondo User) nog een andere rol heeft — bijvoorbeeld een poule-rol of een zelf aangemaakte rol zonder eigen rechten — werd doorgestuurd naar `/vrijwillig`. Zij zien nu gewoon het dashboard op `/`.

## [33.28.0] - 2026-06-26

### Added
- **Diensttypes beheren op de frontend.** Je kunt nu diensttypes toevoegen en bewerken vanuit het Diensten-scherm (knop "Diensttype" en het potloodje), in plaats van in wp-admin. Het formulier dekt naam, omschrijving, VOG/IVA/sleutel-vereisten, capaciteit, kleur en een optionele poule.

### Changed
- **Vrijwilligers-coördinatoren mogen alle vrijwilligers-CPT's bewerken.** De gedeelde-toegangsregel die al voor taakuitleg gold, geldt nu ook voor diensttypes, sjablonen en concrete diensten — ook als die door de seeder of een beheerder zijn aangemaakt. Voorheen kon een coördinator alleen items bewerken die hij zelf had aangemaakt.

### Fixed
- **Potloodje bij diensttypes ging naar de startpagina.** De bewerk-link verwees naar wp-admin en belandde voor niet-admins op de homepage; hij opent nu het nieuwe frontend-bewerkscherm.
- **"Update beschikbaar" werkte niet altijd op PWA-installs.** Bij het herladen bleef de oude service worker de gecachte build serveren, waardoor nieuwe pagina's (zoals een net opgeslagen taakuitleg) onvindbaar leken. De herlaadknop ruimt nu de service worker en caches op vóór het verversen.

## [33.27.0] - 2026-06-16

### Changed
- **Filter "Spelend lid" is nu een Ja/Nee-keuze.** In plaats van alleen spelende leden te tonen, kun je nu ook filteren op niet-spelende leden (geen Spelactiviteit of "-"). De bestaande URL `?spelendLid=1` blijft werken.

## [33.26.0] - 2026-06-16

### Added
- **Filter "Spelend lid" op /leden.** Nieuwe boolean-schakelaar in de sectie Lidmaatschap die leden toont met een ingevulde Spelactiviteit (niet leeg en niet "-"). Werkt door in de export en "selecteer alles".

## [33.25.0] - 2026-06-11

### Added
- **Inklapbare zijbalksecties.** Menu-items met subitems (Leden, Teams, Vrijwilligers, Financiën) hebben nu een chevron waarmee je de subitems in- en uitklapt. De keuze wordt per sectie onthouden in `localStorage`, dus blijft staan tussen bezoeken. De sectie waar je je huidige pagina in zit, staat altijd open.

## [33.24.0] - 2026-06-09

### Added
- **Nieuw posttype Taakuitleg.** Vrijwilligers-gerichte taakinstructies ("hoe gebruik en reinig je de koekenpan") met rich text, inline afbeeldingen en printbare QR-codes.
  - Nieuw CPT `taakuitleg` (`includes/class-post-types.php`), `public`/`publicly_queryable` op `false` — geen SEO-oppervlak. Titel + body (`post_content`, met `editor`/`revisions`-support) + ACF-`relationship` naar één of meer `dienst_type`'s (`acf-json/group_taakuitleg_fields.json`).
  - **Publieke leespagina** op `/uitleg/{slug}` (`includes/class-public-taakuitleg-page.php`) — standalone, print-vriendelijke HTML zonder login, naar het voorbeeld van de betaalpagina. Dit is het doel van de QR-codes; een vrijwilliger scant een sticker zonder in te loggen. Alleen `publish`-status wordt getoond; `noindex`.
  - **Bewerken in de SPA** onder `/vrijwilligers/taakuitleg` (lijst + formulier), gated op de `vrijwilligers`-capability. Gedeeld bewerken voor alle vrijwilligers via een `map_meta_cap`-filter in `class-access-control.php`.
  - **Inline afbeeldingen** in de Tiptap-editor via een opt-in `enableImages`-prop op `RichTextEditor` (upload naar `/wp/v2/media`); bestaande notitie-/taakvelden blijven ongewijzigd.
  - **Printbare QR-codes** (`qrcode`) via een stickervoorbeeld-dialoog; printen gebeurt in een geïsoleerde iframe.
  - Rewrite-regels worden na deploy één keer geflusht via een versie-optie (`rondo_rewrite_rules_version`), zodat `/uitleg/{slug}` zonder handmatige permalink-flush werkt.
- **Rondo-lokale commissie-informatie.** Commissies kunnen nu extra gegevens bevatten die alleen in Rondo worden bijgehouden, te bewerken via een nieuwe "Commissie-informatie"-kaart op de commissie-detailpagina (`/commissies/:id`):
  - `lange_omschrijving` — uitgebreide omschrijving (tekstveld).
  - `taakomschrijving` — wat doet een lid van deze commissie (tekstveld).
  - `uren_aantal` + `uren_periode` — geschatte tijdsinvestering (aantal uren per week/maand).
  - `dagen_flexibel` — vrij tekstveld voor vaste dagen of flexibel.
  - `max_leden` — maximaal aantal leden in de commissie.
  - `max_wachtlijst` — maximaal aantal personen op de wachtlijst.
  - Velden zijn ACF-meta op het `commissie`-posttype, blootgesteld via `wp/v2/commissie`. `uren_periode` (select) en de numerieke velden worden op de client genormaliseerd in `sanitizeCommissieAcf` (lege string → `null`) om de ACF REST-enum/number-schemavalidatie te respecteren.

## [33.23.2] - 2026-05-31

### Added
- **`iva_waived` ook op sjablonen.** Een sjabloon kan nu de IVA-eis voor alle uitgerolde diensten ineens uitschakelen — handig voor de wekelijkse "Kantine bar — zaterdag 08:00"-sjabloon. De expander schrijft `iva_waived` door naar elke nieuw aangemaakte dienst. Bestaande, eerder uitgerolde diensten worden niet aangepast (handmatig aanvinken via dienst-edit blijft mogelijk).

## [33.23.1] - 2026-05-31

### Added
- **Per-dienst IVA-override.** Op `dienst_shift` is een nieuw veld `iva_waived` (ACF + `register_post_meta`) dat de IVA-eis van het diensttype voor één specifieke dienst uitschakelt. Use case: kantine-bardienst op zaterdag voor 15:00 — geen alcoholschenking, dus geen IVA nodig. De checkbox verschijnt alleen in het dienst-formulier als het gekozen diensttype IVA vereist. Server-side enforcement zit in zowel `get_available_shifts` (lijst-filtering) als in `signup` (laatste check).

## [33.23.0] - 2026-05-31

### Added
- **Profielsubpagina's voor certificaten.** `/profile/vog` (nieuw, leesalleen) toont VOG-status, afgiftedatum en vervaldatum + uitleg over het aanvraagproces. `/profile/iva` is de bestaande IVA-uploadpagina, verplaatst van `/vrijwillig/profiel`. Het hoofd-Profiel toont nu een "Mijn certificaten"-sectie met cards naar beide.
- **REST endpoint `GET /rondo/v1/vog/me`** — geeft het lid zelf zijn VOG-status, datum-vog en vervaldatum terug. Read-only; aanvraag/uitgifte regelt de VOG-coördinator extern.

### Changed
- **`/vrijwillig/profiel` redirect naar `/profile/iva`** (bookmarks blijven werken).
- **"Mijn certificaten"-link op `/vrijwillig`** wijst nu naar `/profile` (toont beide subpagina's) in plaats van direct naar de IVA-pagina.
- **Admin IVA-pagina** verwijst nu naar het nieuwe `/profile/iva`-pad.

## [33.22.3] - 2026-05-31

### Changed
- **"Mijn profiel" rechtsboven op `/vrijwillig` → "Mijn certificaten".** Voorkomt verwarring met de algemene `/profile` (nu via zijbalk bereikbaar voor iedereen), en dekt naast IVA ook toekomstige certificaten (VOG, EHBO, KNVB-diploma's).

## [33.22.2] - 2026-05-31

### Changed
- **IVA-blokmelding op `/vrijwillig` herschreven.** "IVA-certificaat ontbreekt of is verlopen" → "Je kunt nog geen bardiensten draaien", met uitleg over wat de IVA-cursus inhoudt en directe link naar de NOC*NSF e-learning.

## [33.22.1] - 2026-05-31

### Changed
- **Kader-routes hard gegate.** `/people`, `/people/:id`, `/people/jubilarissen`, `/teams`, `/teams/:id`, `/kaderlijst`, `/commissies`, `/commissies/:id`, `/todos`, `/feedback`, `/feedback/:id`, `/settings`, `/settings/:tab`, `/settings/relationship-types`, `/settings/custom-fields` redirecten plain leden naar `/vrijwillig` als ze de URL handmatig intypen. Voorheen rendererden ze de pagina-chrome (zonder data dankzij REST-filtering).
- **Profiel-pagina nu in zijbalk voor iedereen.** Plain leden zien daar alleen Account, Thema en Wachtwoord wijzigen. **Meldingen** en **Sportlink koppeling** blijven kader-only; de notification-API wordt voor plain leden niet eens aangeroepen.

## [33.22.0] - 2026-05-31

### Changed
- **Plain leden (account zonder kader-rol) zien een minimale zijbalk.** Voorheen kreeg iedereen die inlogde Dashboard, Leden, Jubilarissen, Teams, Kaderlijst, Commissies, Taken, Feedback en Instellingen te zien — ook leden die alleen voor hun eigen vrijwilligerswerk inloggen. Die items zijn nu gegate achter `requiresKader` (= admin of een `can_access_*`-capability). Een plain lid ziet alleen **Mijn diensten** (`/vrijwillig`).
- **Dashboard `/` redirect naar `/vrijwillig` voor plain leden.** Voorkomt dat een lid zonder kader-rol per ongeluk op het stafdashboard belandt met openstaande taken, ledenstatistieken e.d. Nieuwe component `KaderOrVrijwilligRedirect` in `router.jsx`.
- **Voorbereiding op "elk lid krijgt een account".** Met deze gates blijft de UI bruikbaar voor zowel kader als plain leden zodra accounts breed worden uitgerold.

## [33.21.2] - 2026-05-31

### Changed
- **IVA-knop "Goedkeur" → "Keur goed"** (grammaticaal correcter Nederlands).

## [33.21.1] - 2026-05-31

### Fixed
- **"Reeds aangemeld" in plaats van "Niet beschikbaar" op /vrijwillig.** Shifts waarvoor het lid al ingeschreven is staan ook nog in de "Beschikbaar"-tab zolang er nog plek over is voor anderen. De knop toonde verwarrend "Niet beschikbaar" terwijl `is_signed_up=true` allang in de REST response zat. Vervangen door een groene "Reeds aangemeld"-knop die ook als afmeldknop werkt (hover → rood).

## [33.21.0] - 2026-05-31

### Added
- **"Uitrollen"-knop op de Sjablonen-pagina.** Rolt direct alle actieve sjablonen uit naar concrete diensten voor de komende 12 weken — handig als de gebruiker een sjabloon heeft aangemaakt vóór de auto-expansion live ging, of bestaande sjablonen alsnog wil uitrollen zonder te wachten op de nachtelijke cron. Nieuwe endpoint: `POST /rondo/v1/shift-templates/expand` (vereist `edit_posts`). Geeft `created` (aantal nieuwe diensten) terug. Idempotent — bestaande diensten worden niet gedupliceerd dankzij `find_existing_shift()`.

## [33.20.4] - 2026-05-31

### Changed
- **Sjabloon opslaan rolt direct 12 weken aan diensten uit, niet pas de volgende dag.** `ShiftTemplateExpander::expand_on_template_save()` haakt nu op `acf/save_post` voor `shift_template`-posts en roept dezelfde idempotente `expand_template()` aan die de cron 's nachts gebruikt. Bestaande diensten worden niet gedupliceerd (de `(template_id, start_datetime)`-check in `find_existing_shift()` blokkeert dat). Sjabloon-form invalideert nu ook de `dienst-shifts`-cache zodat de Diensten-lijst direct de nieuwe shifts toont.

## [33.20.3] - 2026-05-31

### Fixed
- **Nieuwe sjabloon/dienst verschijnt direct in het overzicht (geen hard refresh meer).** De QueryClient heeft globaal `refetchOnMount: false` staan; `invalidateQueries` markeerde de lijst alleen als stale en omdat de lijst tijdens het bewerken niet gemount was werd er nooit opnieuw gefetcht. Beide formulieren gebruiken nu `refetchQueries({ type: 'all' })` — dezelfde aanpak als `usePeople.js`.

## [33.20.2] - 2026-05-31

### Fixed
- **Sjabloon `Dag van de week` werd niet bewaard.** ACF's `day_of_week`-select heeft een string-enum (`"1"`–`"7"`); de frontend stuurde een JS-getal, waardoor ACF de waarde stilletjes verwierp en de oude waarde bleef staan (titel wel bijgewerkt, dag niet). Form stuurt nu `String(form.day_of_week)`.

## [33.20.1] - 2026-05-30

### Fixed
- **Sjabloon- en dienst-formulieren tonen en bewaren nu de velden correct.** De frontend las/schreef onder `meta` terwijl ACF deze CPT-velden onder `acf` exposeert; WP REST liet de `meta`-payload stilletjes vallen bij opslag. Resultaat: nieuw aangemaakte diensten/sjablonen hadden geen postmeta (kolommen Start/Eind leeg in het overzicht, edit-form leeg). Zowel `VrijwilligersDienstForm`, `VrijwilligersSjabloonForm`, `VrijwilligersDiensten` als `VrijwilligersSjablonen` lezen/schrijven nu via `acf`. ACF-datums (`active_from`/`active_until`) worden bij weergave van `YYYYMMDD` genormaliseerd naar `YYYY-MM-DD`.
- **Bestaande diensten zonder meta blijven leeg** — handmatig aangemaakte diensten (bv. shift 6810) hebben geen opgeslagen waarden en moeten opnieuw bewerkt of verwijderd worden.

## [33.20.0] - 2026-05-28

### Added
- **Nieuw veld `wacht_op_overschrijving` op personen.** Leden die van een andere club afkomen staan in Sportlink (en dus in Rondo) zodra ze aangemeld zijn, maar hebben pas een voetbalactiviteit zodra de KNVB-overschrijving rond is. Sportlink markeert ze tot die tijd met de Tooltip "Actie van een ander (overschrijving)". De rondo-sync herkent dat nu en zet `wacht_op_overschrijving` op `true`; zodra de overschrijving verwerkt is wordt de flag weer op `false` gezet bij de volgende sync.
  - Read-only ACF-veld onder Basic Information (zelfde plek als Oud-lid).
  - Oranje "Wacht op overschrijving"-badge op de personenlijst (naast Oud-lid) en op de persoondetailpagina (naast Afmelding in de toekomst).
  - Boolean-filter "Wacht op overschrijving" in de Lidmaatschap-sectie van de People-pagina, via nieuwe REST-query `?wacht_op_overschrijving=1` op `GET /rondo/v1/people-filtered`.

## [33.19.0] - 2026-05-28

### Changed
- **Contributievrijstelling sluit niet langer uit van vrijwilligers-doelgroep.** `_exclude_from_contributie` (donateurs, ereleden, Lid van Verdienste, handmatig contributievrij) bepaalde tot nu toe ook of iemand in de vrijwilligers-doelgroep zat — wat conceptueel onjuist is: contributie-vrijstelling en vrijwilligers-vrijstelling zijn losse beslissingen. Vrijstelling van vrijwilligerstaken loopt nu uitsluitend via `VolunteerExemptionResolver` (commissie, staf-rol, betaalde vrijwilliger, handmatige vrijstelling) of via een actieve honorary role (Donateur/Erelid/Lid van Verdienste/Verenigingslid voor het leven met die job_title in `work_history`).
  - Nieuwe `VolunteerEligibilityService::is_active_member()` checkt alleen `former_member`.
  - `is_contributie_member()` is verwijderd (had geen consumers meer).
  - Diagnostic `skipped_non_paying` → `skipped_former_members`; drill-down `get_non_paying_ids()` → `get_former_member_ids()`; REST-categorie `non_paying` → `former_members`.
  - Dashboard- en data-quality-teksten bijgewerkt.

### Removed
- **`/wp-json/rondo/v1/volunteer/data-quality?category=non_paying`** — vervangen door `category=former_members`. Drill-down toont nu alleen ex-leden, niet meer contributievrije leden (want die zitten gewoon in de doelgroep).

## [33.18.0] - 2026-05-28

### Added
- **`?former_member=0|1` query param op `GET /wp/v2/people`** — server-side filter via `rest_person_query`. Voorheen moest de rondo-sync change detector ALLE recent gewijzigde personen ophalen (incl. ACF-blob) en dan in JavaScript op `former_member` filteren; nu kan de query 95% van die rijen op WP_Query-niveau wegfilteren. `former_member=0` matcht ook posts zonder `former_member` meta (zoals net-aangemaakte personen). `former_member=1` matcht alleen oud-leden. Andere waarden negeren we, dus oudere clients blijven ongewijzigd werken.

## [33.17.0] - 2026-05-28

### Changed
- **Oud-leden zijn nu alleen-lezen in Rondo Club.** Sportlink weigert sowieso elke wijziging voor hun lidsoort ("Oud bondslid" / "Oud verenigingslid"), dus elke bewerking werd door de reverse-sync afgewezen en bleef in een oneindige re-detectie-loop hangen (één lid had 17 identieke pogingen sinds februari). Vanaf nu:
  - **Frontend** (`PersonDetail.jsx`) toont een prominente "Oud-lid — alleen-lezen"-banner en verbergt alle bewerk-knoppen wanneer `former_member` waar is. `canEditPeople` wordt onder de motorkap op `false` gezet zodra de persoon als oud-lid geladen is, waardoor de bestaande edit-affordances vanzelf verdwijnen (Bewerken-knoppen, foto-upload, relaties/adressen/contact-modals etc.).
  - **Backend** (`class-rest-people.php`, nieuwe `block_former_member_edits()` op het `rest_pre_insert_person` filter) weigert ACF-edits met HTTP 403 (`rondo_former_member_readonly`) wanneer de bestaande persoon `former_member=true` is en de aanvragende gebruiker geen `manage_options` heeft. Admins (en daarmee de sync-service-account) zijn vrijgesteld zodat de forward-sync z'n werk kan blijven doen.
  - De enige toegestane wijziging voor niet-admins blijft het `former_member`-veld zelf, zodat een beheerder de status kan terugzetten naar actief vóórdat de overige velden bewerkbaar worden.

## [33.16.0] - 2026-05-28

### Added
- **Functiegeschiedenis-paneel toont nu historische teams als tekst** — als een work_history-entry geen gekoppeld team-post heeft maar wel `team_name_text` (gevuld door de player-history-sync voor oude Sportlink-seizoenen), wordt die naam nu getoond. Geldt voor zowel de Functiegeschiedenis-lijst in de Werk-tab als de huidige-positie-regel in de header (bv. "Teamspeler bij Zaterdag E5 (seizoen 2014/'15)").

### Fixed
- **YYYYMMDD-datums in `work_history` worden nu correct gerenderd.** ACF slaat de `date_picker` velden op als `YYYYMMDD` (bv. "20140708"), wat `new Date()` niet parset — dus alle entries die door de sync zijn geschreven toonden tot nu toe een lege " - " in plaats van een datumbereik. Nieuwe `parseAcfDate()`-helper in `formatters.js` herkent beide formaten (YYYY-MM-DD én YYYYMMDD); `isValidDate` delegeert ernaar, en `PersonDetail.jsx` gebruikt de helper voor work_history-datums. Lost zichtbaar het probleem op voor álle bestaande work_history-entries die in compact formaat zijn opgeslagen.

## [33.15.0] - 2026-05-28

### Added
- **`team_name_text` veld op `work_history` repeater** — vrij-tekst teamnaam voor historische Sportlink-teams die niet als post in Rondo Club bestaan (bv. "Zaterdag E5 (seizoen 2014/'15)"). Alleen zichtbaar/gebruikt als het normale Team / Commissie-veld leeg is. Wordt automatisch gevuld door de `player-history`-sync wanneer een Sportlink-team niet matcht met een bestaand Rondo Club-team.

## [33.14.8] - 2026-05-28

### Changed
- **"Actieve leden zonder leeftijdsgroep"-rapport** filtert nu ook honorary leden eruit (Donateur, Erelid, Lid van Verdienste, Verenigingslid voor het leven — komt uit `VolunteerStatus::get_excluded_roles()`, dus volgt de instellingen in Instellingen → Vrijwilligers), én ouders die een directe `Kind`-relatie hebben — ook als hun kind zélf geen leeftijdsgroep heeft (dan wordt er geen gezin-unit gebouwd en bleef de ouder eerder onterecht in de lijst staan).

## [33.14.7] - 2026-05-28

### Changed
- **"Actieve leden zonder leeftijdsgroep"-rapport** filtert nu ook ouders/huisgenoten eruit die al via een gezin-unit (relationships of adres-fallback) gekoppeld zijn. Die hebben terecht geen Sportlink-spelactiviteit en stonden onterecht als data-gap. Wat overblijft zijn alleen nog actieve, contributieplichtige, niet-vrijwilligende, niet-aan-een-gezin-gekoppelde leden zonder leeftijdsgroep — echte sync-issues of leden die als donateur/erelid/contributievrij gemarkeerd moeten worden.

## [33.14.6] - 2026-05-28

### Changed
- **"Actieve leden zonder leeftijdsgroep"-rapport** filtert nu ook huidige vrijwilligers eruit. Vrijwilligers zonder spelactiviteit hebben terecht geen leeftijdsgroep en horen niet in de doelgroep — ze stonden onterecht als data-quality issue gemarkeerd. Backend (`get_skipped_no_leeftijdsgroep_ids()` en de diagnostic-teller) en frontend-intro bijgewerkt.

## [33.14.5] - 2026-05-28

### Fixed
- **Relatie wijzigen gaf 400-fout** voor personen die geen betaalde vrijwilliger zijn. De frontend stuurde `vergoeding_reden: ""` mee in elke ACF-update, maar ACF's REST-schema accepteert alleen de vier gedefinieerde keuzes — niet een lege string. `sanitizePersonAcf()` zet nu, net als bij `gender`, lege waarden voor `vergoeding_reden` om naar `null`.

## [33.14.4] - 2026-05-27

### Removed
- "Status van de uitrol"-blok van het Vrijwilligers-dashboard verwijderd.

## [33.14.3] - 2026-05-27

### Changed
- **"Personen zonder leeftijdsgroep"-diagnostic** filtert nu ex-leden en handmatig uitgesloten leden eruit. Wat overblijft zijn actieve leden waar de Sportlink-sync gehaperd heeft of waar het veld om een andere reden leeg is — daar kan een admin daadwerkelijk iets aan doen. Dashboard copy + drill-down intro bijgewerkt.

## [33.14.2] - 2026-05-27

### Changed
- **Relatie-kwaliteitscheck**: regel "zelfde leeftijdsgroep" verwijderd. Twee mensen in dezelfde Sportlink-groep (bv. allebei Senioren) kunnen prima ouder/kind zijn als het leeftijdsverschil > 14 jaar is. De `age_gap_too_small`-regel vangt het echte probleem af; de `same_age_group`-regel produceerde false positives bij volwassen ouder/kind-koppels die toevallig in dezelfde leeftijdsgroep zaten.

## [33.14.1] - 2026-05-27

### Performance
- **Vrijwilligers-dashboard laadt nu in milliseconden** in plaats van tientallen seconden. Drie wins:
  1. `VolunteerEligibilityService::get_eligibility_view()` en `RelationshipQualityChecker::find_suspect_pairs()` hebben elk een 5-minuten transient-cache. Eerste call doet het zware werk, daarna O(1).
  2. `address_adults_map()` vervangt N losse SQL queries (één per orphaned youth player) door 2 bulk-queries die in PHP de adres→volwassenen-mapping bouwen.
  3. Hot-loop `get_field()` calls voor `leeftijdsgroep`, `birthdate`, `former_member` vervangen door directe `get_post_meta()` — 10–100× sneller in iteraties over 1000+ personen.
- Nieuwe `VolunteerCacheInvalidator` wist beide transients automatisch bij elke person-mutatie (save_post, REST insert/update, ACF save, post delete) zodat data wel vers blijft.
- **Handmatige "Ververs"-knop** rechtsbovenaan het dashboard + nieuwe `POST /rondo/v1/volunteer-cache/refresh` endpoint voor admins die nu meteen iets hebben aangepast en niet 5 minuten willen wachten.

## [33.14.0] - 2026-05-27

### Added
- **Frontend CRUD voor sjablonen en diensten** — geen WP-admin meer nodig voor het beheren van shift_templates en dienst_shifts.
  - `/vrijwilligers/sjablonen` — overzicht van alle sjablonen, sorteerbaar op dag + tijd.
  - `/vrijwilligers/sjablonen/nieuw` en `/vrijwilligers/sjablonen/:id` — create/edit form met dienst_type, dag-van-de-week, start/eindtijd, capaciteit, actief-vanaf/tot, notities. Auto-generated titel.
  - `/vrijwilligers/diensten/nieuw` en `/vrijwilligers/diensten/:id` — ad-hoc dienst form (datetime, capaciteit, status, notities). Bij bestaande diensten is er een sectie "Aanmeldingen" met handmatig-verwijderen-knop per aangemelde persoon.
  - Verwijderknop met confirm op beide editors.
- "Nieuwe dienst" en "Sjablonen" knoppen op het Diensten-overzicht openen nu de frontend forms in plaats van WP-admin.

### Changed
- Recente-diensten-tabel: de titel + actie-icoon linken naar de frontend-editor (`/vrijwilligers/diensten/:id`) i.p.v. WP-admin.



### Added
- **`/vrijwillig/profiel` — lid-facing IVA-upload flow.** Geen WP-admin meer nodig: een lid kiest datum + bestand (PDF/JPG/PNG, max 10 MB), upload, en ziet de huidige status (Geldig / Wacht op goedkeuring / Verlopen / Niet ingeleverd) plus de vervaldatum. Bij upload wordt `iva-approved` automatisch teruggezet zodat de bestuurslid kantine het opnieuw beoordeelt.
- **`POST /rondo/v1/iva/upload`** voor de upload zelf (multipart, gebruikt `rondo_linked_person_id` om het juiste persoonsrecord te vinden).
- **`GET /rondo/v1/iva/me`** voor de lid-facing status — geen admin-cap nodig.
- "Mijn profiel"-link rechtsbovenaan `/vrijwillig` en directe deeplink in de IVA-hard-block banner.

### Changed
- Welkomstmail voor nieuwe vrijwilligers verwijst nu naar **Vrijwilligers → Mijn profiel** voor het uploaden van het IVA-certificaat in plaats van "mail het naar de kantinebeheerder".
- Admin-IVA-pagina footer verwijst niet meer naar de WP-admin person-bewerk-flow.

## [33.12.0] - 2026-05-27

### Added
- **Relatie-kwaliteitscheck** — `RelationshipQualityChecker` doorloopt alle `relationships`-entries en vlagged ouder/kind-koppels met te klein leeftijdsverschil (vaak in werkelijkheid siblings) en sibling-koppels met een wel erg groot verschil. Drie regels: zelfde leeftijdsgroep (rood), <14 jaar verschil (amber), >30 jaar voor siblings (paars).
- **`GET /rondo/v1/relationship-quality`** retourneert de verdachte paren met namen, thumbnails en leeftijdsgroepen. Aantal verdachte relaties zit ook in de `diagnostics` van `/volunteer-eligibility` zodat de Datakwaliteit-kaart in één call alles kan tonen.
- **`/vrijwilligers/relatie-check`** drill-down pagina toont de paren met een directe link naar elke persoonspagina om het `relationship_type` te corrigeren. InverseRelationships hangt de wijziging automatisch aan de andere kant aan.
- Nieuwe rij op de Datakwaliteit-kaart die naar deze pagina linkt.

## [33.11.0] - 2026-05-27

### Changed
- **Alleen spelend/contributie-plichtige leden vallen onder de vrijwilligersplicht.** `VolunteerEligibilityService` filtert speler- en gezin-trigger-personen nu op `is_contributie_member()`: ex-leden (`former_member`) en handmatig uitgesloten leden (`_exclude_from_contributie`) tellen niet meer mee. Ouders en huisgenoten in een gezin-unit worden niet gefilterd — het kind blijft het ankerpunt.
- Nieuwe diagnostic `skipped_non_paying` op `GET /rondo/v1/volunteer-eligibility` + drill-down `/vrijwilligers/datakwaliteit/non_paying` zodat admins kunnen zien wie er buiten de doelgroep valt en waarom (donateurs, ereleden, contributievrij, ex-leden).

## [33.10.0] - 2026-05-27

### Added
- **Doorklik-pagina's voor de Datakwaliteit-categorieën.** Elk telcijfer op het Vrijwilligers-dashboard linkt nu naar een eigen pagina `/vrijwilligers/datakwaliteit/{category}` met de daadwerkelijke personen + adres, leeftijdsgroep en aantal relaties, plus directe link naar de persoonspagina om de data te repareren.
  - `orphan` — JO16- spelers zonder ouder-relatie én zonder huisgenoot.
  - `address_fallback` — personen waar het gezin uit gedeeld adres is afgeleid (gegroepeerd per adres voor context).
  - `missing_leeftijdsgroep` — personen zonder leeftijdsgroep-veld.
- **`GET /rondo/v1/volunteer-data-quality/{category}`** levert de personen achter elke categorie. Drie nieuwe public methods op `VolunteerEligibilityService`: `get_orphan_youth_ids()`, `get_address_fallback_person_ids()`, `get_skipped_no_leeftijdsgroep_ids()`.

## [33.9.0] - 2026-05-27

### Changed
- **Eligibility-derivatie verliest geen JO16-spelers meer.** Voorheen dropte `VolunteerEligibilityService` stilletjes elke jeugdspeler zonder ouder-relatie én zonder gedeelde-adres-volwassene. Nu krijgt elk JO16-kind gegarandeerd een gezin-unit, met een `data_quality` vlag (`ok` / `address_fallback` / `orphan`). Ook personen zonder `leeftijdsgroep` worden niet meer onzichtbaar — ze worden geteld als diagnostic.
- **`GET /rondo/v1/volunteer-eligibility`** retourneert nu een `diagnostics` blok met: aantal gezinnen via relaties, via adres-fallback, orphan-gezinnen, en het aantal personen overgeslagen wegens ontbrekende `leeftijdsgroep`.
- **Vrijwilligers-dashboard toont een "Datakwaliteit"-kaart** zodra een van de diagnostics > 0 is, met klikbare uitleg per categorie. Helpt admins gericht stuk-voor-stuk de relaties of leeftijdsgroep-velden bij te werken.

Verklaart waarom het Gezin-totaal eerst te laag was: een fors deel van de JO16-spelers heeft (nog) geen ouder-record in `relationships`.

## [33.8.2] - 2026-05-27

### Fixed
- **IVA-pagina gaf 400.** `VrijwilligersIva` riep `/rondo/v1/people/filtered?per_page=1000` aan terwijl die endpoint `per_page` op 100 capt. Vervangen door een dedicated `GET /rondo/v1/iva/people` endpoint dat alleen de personen met IVA-relevante velden teruggeeft (datum-iva, iva-certificaat of iva-approved). Geen paginering nodig — typische scope is tientallen records. De status (missing/pending/valid/expired) wordt server-side bepaald via `IvaStatus`, dus de UI hoeft geen datum-rekenwerk meer te doen.

## [33.8.1] - 2026-05-27

### Changed
- **Ouderplicht uitgebreid van t/m JO15 naar t/m JO16.** `VolunteerEligibilityService::YOUTH_MAX_AGE` is opgerekt naar 16 (was 15). Spelers in "Onder 16" en hun ouders vallen nu in de doelgroep. `ADULT_MIN_AGE` blijft 17 — geen gap. Dashboard copy en interne docstrings bijgewerkt.

### Fixed
- **Vrijwilligers-dashboard "Status van de uitrol"** liet nog steeds zien dat IVA-geldigheidstermijn, multi-child-regel en boete-pipeline op het bestuur wachtten. Het bestuur heeft alles besloten — copy bijgewerkt om de feitelijke status weer te geven.

## [33.8.0] - 2026-05-26

### Added — Member-facing /vrijwillig surface (Fase D #4)

- **`/vrijwillig` route** — logged-in members see their personal obligation card (X van Y diensten gedaan, progress bar, status bucket), two tabs (Beschikbaar / Mijn diensten), and one-click signup/afmelden. Page resolves the caller via `rondo_linked_person_id` user meta; unlinked accounts get a friendly "contact ledenadministratie" prompt instead of a stack trace.
- **Hard-block banners** for missing VOG or IVA per #8/#9 — the same eligibility-filtered shift list hides VOG-/IVA-vereiste shifts until the cert is valid (bestuursbesluit: hard block, no soft warning route).
- **Overlap warning** — when signing up for a shift that overlaps with an existing assignment the server returns `overlap_warning` with a `can_force=true` hint; the UI shows a "toch aanmelden" prompt.
- **Auto-fill on capacity** — signups that reach capacity flip the shift status to `vol`; afmeldingen flip it back to `open`.
- **Pool-only shifts** are hidden from non-pool members. `dienst_type.required_pool` (commissie post id) is honored server-side.
- **`GET /rondo/v1/my-shifts`** returns the caller's assigned + completed shifts plus the decorated obligation unit and exemption (if any) for the current season.
- **`GET /rondo/v1/shifts/available`** lists open shifts within the 84-day window, filtered by eligibility/VOG/IVA/pool.
- **`POST /rondo/v1/shifts/{id}/signup`** and **`/cancel`** drive the member flow. Afmelden is altijd toegestaan (bestuursbesluit) tot de shift voltooid is.

### Operational follow-up (not in this release)

Member-facing flow assumes Magic Login is configured on production and that eligible members have WP-accounts with `rondo_linked_person_id` set. Bulk-provisioning of accounts for the full eligible pool is a one-time operation that happens outside the codebase.

## [33.7.0] - 2026-05-26

### Added — Volunteer Policy: trainings/leider exemption UI, team kickoff, welkomstmail

- **Settings → Beheer → Rollen** now has a "Staf-rollen — vrijgesteld van vrijwilligersplicht" checkbox section below the player/excluded matrix (#12). Defaults to the seven board-approved roles (Trainer, Hoofdtrainer, Assistent-trainer, Leider, Teammanager, Coördinator, Scheidsrechter); admin can adjust per club's actual Sportlink job-title spelling. Persists via the existing `/rondo/v1/volunteer-roles/settings` endpoint.
- **Team CPT gets `kickoff_done_at` (date) + `kickoff_notes` (textarea)** ACF fields exposed in REST (#13). Lets Guido tick off the per-team vrijwilligersbeleid-gesprek with optional notes — input for the dashboard "kickoffs nog te doen" widget (Fase D follow-up). Website-uitleg-pagina blijft in het Astro-project.
- **Welkomstmail voor nieuwe vrijwilligers** is uitgebreid met een vrijwilligersbeleid-blok (#14): 2-diensten-plicht in het kort, links naar VOG/IVA, en de uitleg dat trainers/commissieleden/betaalde vrijwilligers automatisch vrijgesteld zijn. Volledig editable in **Settings → Beheer → Welkomstmail → Nieuwe vrijwilliger**.

## [33.6.0] - 2026-05-26

### Added — Volunteer Policy scheduling core + sancties (Fase C & E)

Implements every roadmap item that the 2026-05-26 bestuursvergadering unblocked.

- **Multi-child scaling (#6).** `VolunteerEligibilityService` now applies the contribution-discount rule: kid 1 = 2 diensten, kid 2 = 1,5 (75%), kid 3+ = 1 elk, floor-rounded. Each gezin unit carries a `child_count` plus the scaled `required_count`. The single-person resolver merges all youth children before scaling so a parent of 3 kids sees the full 4-diensten obligation.
- **IVA 5-year validity (#9).** New `Rondo\Volunteer\IvaStatus` helper with status enum (missing / pending / valid / expired), `expires_at()` and `needs_renewal_reminder()` (3-month window). New REST: `GET /rondo/v1/iva/{person_id}/status`, `POST /rondo/v1/iva/{person_id}/approve` (replaces the previous direct ACF write).
- **`rondo_iva_approve` capability + `rondo_iva_approver` role** for the bestuurslid kantine. Administrator and `rondo_bestuur` inherit it. IVA approval endpoint is gated on this cap.
- **IVA admin UI extended:** new "Geldig" / "Verlopen" tabs, dedicated "Verloopt" column with red highlighting when expired. Approval uses the new dedicated endpoint.
- **`VolunteerObligationCalculator` service (#6).** Per-unit counter: required / completed / pending / no-show counts + a status bucket (voldaan / op-weg / risico / geen-actie). Transient cache (`rondo_vobligation_*`, 5 min TTL) auto-invalidated by shift completion and no-show events. Aggregate dashboard stats too.
- **No-show endpoint (#6).** `POST /rondo/v1/shifts/{id}/no-show` (+ `revert=true` to undo). 72-hour window after `end_datetime` is enforced. Fires `rondo_volunteer_no_show_marked` action.
- **Hourly shift-completion cron (#6).** `rondo_complete_shifts` flips shifts past `end_datetime + 1h` to `voltooid`, clears obligation cache.
- **`VolunteerFineGenerator` (#7).** Hooks `rondo_volunteer_no_show_marked` and creates a €30 `rondo_invoice` with `invoice_type=volunteer_fine`, routed to the primary parent (first `relationship_type=parent` entry on the child's repeater) or the player themselves for O17+. Idempotent — back-references the shift to prevent double-billing. New invoice-number prefix `V` (e.g. `2026V0001`).
- **Daily `ShiftTemplateExpander` cron (#3b).** Rolls out `shift_template` records into concrete `dienst_shift` posts for the next 84 days. Idempotent — keyed on (template_id, start_datetime).
- **`GET /rondo/v1/volunteer-obligations`** — surfaces the decorated units + aggregate dashboard stats consumed by the Vrijwilligers dashboard.

### Changed
- `invoice_type` enum on `rondo_invoice` accepts `volunteer_fine` (was `discipline|membership|manual`). All REST validators and the InvoiceNumbering format map updated accordingly.

## [33.5.0] - 2026-05-26

### Added — Volunteer Policy admin section (Fase B)

- **New top-level Vrijwilligers section in the sidebar** with four sub-routes:
  - `/vrijwilligers` — Dashboard with eligibility stats (totaal, gezinnen, spelers) and quick navigation cards.
  - `/vrijwilligers/vog` — VOG management (existing page accessible at both the legacy `/vog` and the new canonical path).
  - `/vrijwilligers/iva` — Three-tab IVA approval queue (Wacht op goedkeuring / Goedgekeurd / Niet ingeleverd) with one-click approve/intrekken.
  - `/vrijwilligers/diensten` — Diensttype catalog (cards with VOG/IVA/sleutel badges, capacity) + recent shifts list, links into WP admin for editing.
  - `/vrijwilligers/vrijstellingen` — Filterable view of vrijgestelde personen by reason (commissielid / trainer-leider / betaalde vrijwilliger / handmatig).
- **`VrijwilligersRoute` capability guard** mirrors the existing `VOGRoute` / `FinancieelRoute` pattern; uses `can_access_vrijwilligers` from the current-user response.
- **API client additions:** `getVolunteerEligibility()`, `getVolunteerExemption()`, `getManagedCommissies()`.

## [33.4.0] - 2026-05-26

### Added — Volunteer Policy foundation (Fase A)

Backend foundation for the AWC vrijwilligersbeleid. No user-visible UI changes yet — Fase B will surface this in a Vrijwilligers admin section. See `.planning/VOLUNTEER-POLICY-ROADMAP.md` for the full plan.

- **`rondo_vrijwilligers` capability + role.** Mirrors the existing `vog` / `financieel` / `ledenadministratie` pattern. `rondo_bestuur` inherits it; administrators auto-receive it. New pool roles: `rondo_pool_schoonmaak`, `rondo_pool_activiteiten`, `rondo_pool_werkploeg`. `can_access_vrijwilligers` flag added to `GET /rondo/v1/user/current`.
- **Three new CPTs** (admin-only): `dienst_type` (task catalog), `shift_template` (seasonal recurring rules), `dienst_shift` (concrete scheduled shifts). Includes ACF field groups and REST-exposed post meta.
- **`VolunteerSeeder`.** Idempotent on-activation seed of six initial dienst types (Terreinmeester, Kantine bar/keuken-prep/keuken-verkoop, Schoonmaak, Terreinonderhoud) and three Rondo-managed pool commissies (Schoonmaakpoule, Activiteitenpoule, Werkploeg terreinonderhoud). Stored option `rondo_volunteer_pool_commissies` maps pool slugs to commissie IDs.
- **`VolunteerExemptionResolver`.** Single-source-of-truth service for the 4 auto + 1 manual vrijstellingsroutes (active commissie / staff role / betaalde vrijwilliger / handmatig). Consumed by every downstream feature so we never duplicate the rule.
- **`VolunteerEligibilityService` + `GET /rondo/v1/volunteer-eligibility`.** Pure derived view of the eligible units per KNVB-seizoen — one gezin-unit per huishouden with a JO15- player (parents-relationship primary, address fallback), one speler-unit per O17+ player. Multi-child scaling defaults to per-gezin (board decision pending).
- **`GET /rondo/v1/volunteer-exemption/{person_id}`.** Returns the resolved exemption reason for a single person, or null.
- **`GET /rondo/v1/managed-commissies`.** Public list of Rondo-managed commissie IDs so `rondo-sync` can skip them during its untracked-commissie cleanup. The `rondo-sync` repo's `submit-rondo-club-commissies.js` now consumes this whitelist.
- **`VolunteerStatus::OPTION_STAFF_ROLES` + default list** (Trainer, Hoofdtrainer, Assistent-trainer, Leider, Teamleider, Teammanager, Coördinator, Scheidsrechter). Surfaced in `GET/POST /rondo/v1/volunteer-roles/settings` next to `player_roles` and `excluded_roles` so admins can refine via the Capabilities settings UI.
- **New ACF field group on `person`:** `betaalde_vrijwilliger` + `vergoeding_reden` + `vergoeding_tot` (vrijwilligersvergoeding), `vrijgesteld_handmatig` + `vrijstelling_reden` + `vrijstelling_seizoen` (handmatige vrijstelling), `datum-iva` + `iva-certificaat` + `iva-approved` (IVA alcoholtraining tracking — admin-approval flow).

### Deferred (board decisions)
- Multi-child scaling rule for ouderplicht (#6).
- Boete-pipeline (#7) — trigger, ontvanger, vrijkoop, bedrag.
- VOG bulk-rollout mechanism (#8).
- IVA geldigheidstermijn (#9).

## [33.3.1] - 2026-05-26

### Added
- **New `ledenadministratie` capability and `rondo_ledenadministratie` role.** Admins now control who can see the Leden → Onboarding screen and send onboarding emails. Editable in **Instellingen → Beheer → Capabilities** (Ledenadministratie column) and `Rollen` (the new base role). Administrators auto-receive the capability; `rondo_bestuur` includes it.
- `can_access_ledenadministratie` flag on `GET /rondo/v1/user/me`.

### Changed
- **Onboarding screen is now gated behind the new `ledenadministratie` capability** (previously visible to every approved user). The sidebar item disappears for users without it; direct navigation to `/people/onboarding` yields the "Geen toegang" page. `POST /rondo/v1/people/onboarding-email` rejects callers without the capability (admins always pass).

## [33.3.0] - 2026-05-26

### Added
- **People list: "Nieuw lid dit seizoen" filter.** New boolean filter on the People list (under Lidmaatschap) that shows every member whose `lid-sinds` (membership start date) falls inside the current Dutch sports season (1 July through 30 June). Same season-window logic as "Afgemeld dit seizoen" but on the opposite end of the membership lifecycle. Backed by `lid_sinds_season=1` on `GET /rondo/v1/people`. Does NOT auto-include former members — the goal is current members who joined this season, not people who joined and already left.
- When this filter is active, the People list force-shows `Lid sinds` and `Type lid` as the first two columns after Name (parallel to how the cancellation filter force-shows lid-sinds + lid-tot). User's stored Column Settings are untouched while the filter is off.

### Changed
- DRY: extracted the season-window computation in `class-rest-people.php` into a private `get_current_season_window()` helper shared by `lid_tot_season` and `lid_sinds_season`. Behaviour unchanged for the existing filter.

## [33.2.2] - 2026-05-26

### Changed
- People list filter sections re-tuned: `Foto datum` moved to **Persoon** (it's a profile attribute, not a VOG-volunteer concern) and `Gewijzigd` moved to **Administratief** (the Activiteit section is gone — recent-edits sits better with bookkeeping filters like financiële blokkade).

## [33.2.1] - 2026-05-26

### Changed
- **People list filter dropdown is now grouped + two-column.** Filters are organised into named sections (Lidmaatschap / Persoon / Activiteit / Vrijwilliger & VOG / Administratief) and laid out in a two-column grid on screens ≥ 640px (single column below). The panel widens from 256px → 576px on roomy viewports, caps at 80vh with internal scroll, and clamps its left edge so the wider panel can't run off the right side of the viewport. Resolves the "too tall to fit on a laptop screen" complaint without losing any filters.
- `createColumn()` accepts an optional `filterSection` argument (surfaced as `meta.filterSection`) — columns without a section land in a default "Overige" group. Backwards-compatible: existing consumers (NogTeFactureren, CommissiesList, PeopleAnniversaries) still render correctly without sections.

## [33.2.0] - 2026-05-26

### Added
- **Onboarding screen for new members and new volunteers.** New page under Leden → Onboarding with two tabs: Nieuwe leden (lid-sinds ≤ 30 days, no member onboarding email sent) and Nieuwe vrijwilligers (vrijwilliger-sinds ≤ 60 days, huidig-vrijwilliger=1, no volunteer onboarding email sent). Each row has a Verstuur button; the toolbar has a multi-select bulk send. Sent recipients drop out of the list automatically because the server stamps a timestamp on the person.
- **Two new ACF datetime fields on person:** `onboarding-email-lid-sent` and `onboarding-email-vrijwilliger-sent` (readonly). Server stamps these on successful send so the same person can't be re-onboarded for the same type.
- **Two new welkomstmail templates.** Settings → Beheer → Welkomstmail now has three sub-tabs: Account aanmaken (existing), Nieuw lid (new), Nieuwe vrijwilliger (new). Each onboarding template stores subject + HTML body; supports `{first_name}`, `{infix}`, `{last_name}`, `{full_name}`, `{email}`, `{club_naam}` placeholders. Templates fall back to a sensible Dutch default when unset.
- **New REST endpoints:**
  - `POST /rondo/v1/people/onboarding-email` — body `{ person_ids: int[], type: 'lid'|'vrijwilliger' }`. Sends per person, stamps the timestamp only on a successful `wp_mail()`, returns per-id status (sent / already_sent / no_email / send_failed / not_found). People with no email are reported back, not errored.
  - `GET|POST /rondo/v1/onboarding/email-settings/{lid|vrijwilliger}` — read/update the new welkomstmail templates (admin only).
  - `GET /rondo/v1/people/filtered` gains two parameters: `onboarding_new_members=1` and `onboarding_new_volunteers=1`.
- Onboarding emails get a timeline entry on the person via `CommentTypes::create_email_log()`, same as account-provisioning welcome emails.

### Fixed
- Birthday entries in the daily digest email and the dashboard reminder widget now display the person's birth year (instead of the current year) and append the age they're turning, e.g. `15 mei 1990 (wordt 36)`.
- Credit invoice emails now use the dedicated credit template body and subject instead of the regular payment-request template. `InvoiceEmailSender::send()` now detects `_invoice_kind === 'credit'` before template selection and pulls `FinanceConfig::get_credit_email_template()` and `get_credit_email_subject()`. Previously only the heading was swapped, so credit invoices still went out with "pay this amount" body copy + QR code + betaallink placeholders.

### Added (other)
- `rondo_finance_credit_email_subject` option + settings UI field for configuring the credit invoice email subject (default: `Creditfactuur {factuur_nummer} - {organisatie_naam}`).

## [33.1.1] - 2026-05-26

### Changed
- When the "Afgemeld dit seizoen" filter is active, the People list now force-shows `Lid sinds` and `Lid tot` as the first two columns after Name. User's stored Column Settings are untouched — the override only applies while the filter is on, so the matching reason is always visible without manual column tweaking.

## [33.1.0] - 2026-05-26

### Added
- **People list: "Afgemeld dit seizoen" filter.** New boolean filter on the People list that shows every member whose `lid-tot` (membership end date) falls inside the current Dutch sports season (1 July through 30 June). The server computes the season window from `today`: before 1 July it spans (year-1)-07-01 → year-06-30, on/after 1 July it spans year-07-01 → (year+1)-06-30. Backed by `lid_tot_season=1` on `GET /rondo/v1/people`. Auto-flips `include_former=1` on the server because Sportlink marks members as former once their `lid-tot` has passed, so without it the season's cancellations would silently disappear from the list.
- **`Lid tot` as a list column.** Added `lid-tot` to the available Sportlink columns so it can be enabled via Column Settings, sorted on, and exported via CSV. Pairs naturally with the new filter — turn on the filter, add the column, sort by date.

## [33.0.0] - 2026-04-09

### Changed
- **Fee system god class retired.** `Rondo\Fees\MembershipFees` (2,137 lines, 65 methods) has been decomposed into 8 focused classes across 5 direct-style phases (214–218) of the v33.0 Fee Service Decomposition milestone. No user-visible behaviour changes — this is a pure internal refactor, validated at every phase with a production fee snapshot diff (4,021 active members) and (for phases 217–218) a `wp option list` byte-for-byte diff of all 101 `rondo_*` option keys.
- Phase 214: Extracted `Rondo\Fees\FeeCategoryResolver` (362 lines) with 8 category-matching methods (`predict_next_season_age_class`, `get_category_by_age_class`, `get_category`, `get_category_by_team_match`, `get_category_by_werkfunctie_match`, `is_recreational_team`, `is_donateur`, `find_recreational_team_ids`). Added the `bin/fee-snapshot.sh` / `bin/fee-snapshot.php` regression harness used by every subsequent phase. `is_donateur` signature changed from `int $person_id` to `array $werkfuncties` so the resolver stays stateless.
- Phase 215: Extracted `Rondo\Fees\FamilyGroupingService` (487 lines) with 7 family-discount methods (`build_family_groups`, `get_family_key`, `recalculate_all_family_positions`, `recalculate_family_positions_for_person`, `clear_all_family_discount_meta`, `normalize_postal_code`, `extract_house_number`). Fixed the STRU-04 coupling smell in `FeeCacheInvalidator`: it now holds a typed `FamilyGroupingService` property instead of reaching through a god-object reference.
- Phase 216: Extracted `Rondo\Fees\FeeCalculator` (454 lines) with the 4 fee-math methods (`calculate_fee`, `calculate_fee_with_family_discount`, `calculate_full_fee`, `get_prorata_percentage`). Explicit typed constructor collaborators per STRU-02. The `FeeCalculator ↔ FamilyGroupingService` cycle is broken with a deferred callable on `FamilyGroupingService`. `get_effective_werkfuncties` and `normalize_werkfuncties_for_fee_match` promoted from private to public.
- Phase 217: Extracted `Rondo\Fees\MembershipFeeSettings` (590 lines) with 26 Options API storage methods + 2 legacy payload migrations (`maybe_migrate_age_classes`, `maybe_migrate_matching_rules`). Zero constructor dependencies. The matching-rules migration inlines its own recreational-team lookup to avoid coupling the settings repository to `FeeCategoryResolver`. 42 call sites across 4 files (`class-rest-fees.php`, `class-public-payment-page.php`, `class-bulk-invoice-creator.php`, `class-rest-google-sheets.php`) rewired to go through `$fees->settings()->X()`.
- Phase 218: **Deleted `includes/class-membership-fees.php` entirely** (Option A from the roadmap). Remaining methods distributed into three new focused classes: `Rondo\Fees\FeeCache` (277 lines, 10 cache/snapshot storage methods), `Rondo\Fees\PersonFeeContext` (244 lines, 4 person-data helpers with zero dependencies), and `Rondo\Fees\FeeServices` (193 lines, static service locator with 6 lazy accessors and zero methods of its own). 17 `new MembershipFees()` instantiations deleted and ~74 method calls rewired to `FeeServices::accessor()->X()` across 5 files.
- `FeeCacheInvalidator` constructor now pulls its `FeeCache` and `FamilyGroupingService` references from `FeeServices` instead of constructing its own `MembershipFees` instance.

### Fixed
- `bin/deploy.sh` wrinkle documented: rsync doesn't `--delete` theme files, so Phase 218's deleted `class-membership-fees.php` required a manual `ssh + rm + composer dump-autoload -o --quiet + wp cache flush` to clear the orphan on production. See `.planning/phases/218-retire-membershipfees/NOTES.md` for the recipe.

### Removed
- `includes/class-membership-fees.php` — the god class is gone.
- `MembershipFees::get_fee_for_person()` (non-cached variant) — dead code, no callers.
- `MembershipFees::get_calculation_status()` — dead diagnostic, never wired into any REST endpoint or UI.

## [32.8.0] - 2026-03-30

### Changed
- Dashboard now loads with a single API call (down from 10): user profile, dashboard settings, VOG counts, discipline case count, and todos all consolidated into `/rondo/v1/dashboard`
- Dashboard API response preloaded via fetch in wp_head so the browser starts fetching before JS boots
- Birthday reminders query rewritten with SQL date math instead of loading all people and filtering in PHP
- Anniversary data cached in a shared transient (1 day TTL) instead of per-user since the data is the same for all users
- Added composite database index on wp_postmeta (meta_key, meta_value) for faster dashboard count queries
- Anniversary query loads only person IDs first, does date math on raw meta, then loads full objects only for matches
- Replaced 3 separate WP_Query count queries (people, volunteers, open feedback) with a single SQL query
- VOG counts computed server-side in one SQL query instead of 3 separate filtered people API calls
- Transient cache TTL increased from 5 to 15 minutes (with same invalidation triggers)
- Frontend staleTime aligned to 15 minutes to match server cache
- Removed debug console.log from useDashboard hook

## [32.6.1] - 2026-03-15

### Changed
- Dashboard REST endpoint now uses transient caching (5-minute TTL per user) with automatic invalidation on post/comment changes
- Fixed N+1 query in `get_recently_contacted_people()` — single batched query with meta cache warmup instead of individual `get_post()` calls
- Pre-filter former members in anniversary query at database level instead of per-row PHP checks
- Added `update_post_meta_cache` to recent people query to reduce ACF field lookups
- Added `staleTime` to `useDashboardSettings()`, `useTodos()`, `useCurrentSeason()`, and discipline case count queries to prevent unnecessary refetches

## [32.6.0] - 2026-03-13

### Changed
- Extracted `/user/*` REST endpoints into new `Rondo\REST\UserSettings` controller
- Extracted `/users/*` REST endpoints into new `Rondo\REST\Users` controller
- Extracted `/reminders/*` and `/anniversaries/*` REST endpoints into new `Rondo\REST\Reminders` controller
- Extracted `/vog/*` REST endpoints and person/discipline-case response filters into new `Rondo\REST\Vog` controller
- Extracted `/fees/*`, `/membership-fees/*`, `/current-season`, and billing settings into new `Rondo\REST\Fees` controller
- Moved `get_sportlink_fields()` static method from `Api` to `UserSettings` class
- Reduced `class-rest-api.php` from 7,854 to 3,566 lines (-4,288 lines, 55% reduction)
- Updated `class-rest-custom-fields.php` to reference `UserSettings::get_sportlink_fields()`
- Replaced `\RONDO_Reminders` alias usage with proper `\Rondo\Collaboration\Reminders` in extracted controllers
- Extracted `/lettermint/*` REST endpoints into new `Rondo\REST\Lettermint` controller
- Extracted `/finance/settings`, `/finance/branding` into new `Rondo\REST\FinanceSettings` controller
- Extracted capability matrix, age-group access, volunteer roles, werkfuncties, custom roles into `Rondo\REST\Capabilities` controller
- Extracted shared post-sharing code (check_post_owner, get_shares, add_share, remove_share) to `Base` class, eliminating ~390 duplicated lines across People/Teams/Commissies
- Added shared `upload_entity_logo` and `set_entity_logo` helper methods to `Base` class
- Removed 18 unused backward-compatibility class aliases from `functions.php` (kept 13 that are still referenced)
- Removed orphaned cron cleanup code for hooks removed in v29.0
- Final `class-rest-api.php` size: 1,620 lines (79% reduction from 7,854)

## [32.5.0] - 2026-03-13

### Added
- Invoice detail: "Markeer als onbetaald" button on paid invoices to revert status back to "Verstuurd"
- Backend audit trail for marking invoices as unpaid (`_manually_marked_unpaid_at`, `_manually_marked_unpaid_by`)
- Unpaid audit trail fields included in invoice detail API response

### Changed
- Marking an invoice as unpaid preserves the original sent date and due date instead of overwriting them

## [32.4.0] - 2026-03-12

### Added
- "Rol toevoegen" input on Capabilities tab — admin can create custom roles from the UI
- Delete button (trash icon) per custom role on Capabilities tab with confirmation dialog
- `is_custom` flag in capability matrix API response to distinguish base vs custom roles

### Changed
- Ledendata hint text corrected from "Geen selectie = alle leden" to "Geen selectie = geen leden"
- Ledendata display shows "Geen leden" (not "Alle leden") for roles without age-group config
- Capabilities matrix table: sticky first column with horizontal scroll for many-column support
- Functies mapping table: sticky first column with horizontal scroll
- Commissie mapping table: sticky first column with horizontal scroll

## [32.3.0] - 2026-03-12

### Added
- Custom role management — admin can create and delete custom roles via REST API (`POST/DELETE /rondo/v1/settings/roles`)
- Dynamic role system — `UserRoles::get_all_roles()` merges built-in base roles with admin-created custom roles from wp_option
- Custom roles automatically appear in capability matrix, Functies mapping, and Commissie mapping
- Custom roles included in CapabilitySync (syncable from Sportlink functies)
- API client methods `createCustomRole()` and `deleteCustomRole()` for frontend

### Changed
- **BREAKING (security):** Ledendata default inverted — roles without age-group config and without management capabilities now see **zero members** instead of all members. Management-capability users (fairplay, vog, financieel, etc.) are unaffected.
- `UserRoles::ROLES` renamed to `UserRoles::BASE_ROLES` — all consumers updated to use `get_all_roles()` for dynamic role resolution
- Empty age-group arrays in filter queries use safe SQL (`1 = 0` or impossible match) instead of invalid `IN ()` syntax

## [32.2.0] - 2026-03-12

### Added
- Age-group info banner on People list showing permitted leeftijdsgroepen for restricted users
- Access-denied message on PersonDetail for age-group restricted persons (distinct from generic errors)
- Kaderlijst bypass for age-group filtering — snapshot rebuild works correctly for all users

## [32.1.0] - 2026-03-12

### Added
- Age-group access filtering — per-role leeftijdsgroep restrictions for member data visibility
- "Ledendata" column in Settings → Beheer → Capabilities with multi-select per role
- REST endpoints `GET/POST /rondo/v1/settings/age-group-access` for age-group access configuration
- `permitted_age_groups` field in `/rondo/v1/user/me` response
- Users with management capabilities (manage_options, fairplay, vog, financieel, toegangscontrole, manage_clothing) bypass age-group filtering automatically

## [32.0.0] - 2026-03-12

### Added
- Role-capability matrix UI in Settings → Beheer → Capabilities subtab — admin can view and toggle 5 custom Rondo capabilities (fairplay, vog, financieel, toegangscontrole, manage_clothing) per role
- REST endpoints `GET/POST /rondo/v1/settings/capability-matrix` for reading and updating role capabilities

### Changed
- All 6 `current_user_can('administrator')` checks replaced with `current_user_can('manage_options')` for proper capability-based authorization
- Role capability system changed from hardcoded constants to admin-configurable matrix via WordPress role definitions

### Fixed
- `register_role()` no longer re-adds capabilities to existing roles, allowing matrix changes to persist across page loads

## [31.15.0] - 2026-03-12

### Changed
- Person detail page: hide Relaties card when person has no relationships
- Person detail page: show Account card only when person has a linked WordPress account (instead of for all volunteers)
- Person detail page: tab labels now show item counts (Tijdlijn, Rollen, Kleding, Tuchtzaken)

### Removed
- Person detail page: VOG status pill removed from person header (VOG info still available in VOG card on profile tab)

## [31.14.0] - 2026-03-12

### Added
- Credit badge (rose) and "Credit" filter option on the Facturen list page — credit invoices now display a distinct rose "Credit" badge instead of cyan "Handmatig", and can be filtered separately via the Type filter

## [31.13.1] - 2026-03-12

### Removed
- iCal feed feature — deleted `ICalFeed` class, all PHP/JS references, and developer documentation

## [31.13.0] - 2026-03-12

### Added
- Audit trail bij handmatig betaald markeren — toont wie en wanneer in de Betaalgegevens kaart

## [31.12.0] - 2026-03-12

### Added
- Spelactiviteit field displayed in Sportlink card on person profiles
- "Spelactiviteit zonder team" filter in People list to find people with a spelactiviteit but no team assigned

## [31.11.0] - 2026-03-12

### Added
- Confirmation dialog before toggling contributie exclusion/inclusion with Dutch messages
- Immediate FinancesCard refresh after exclusion toggle (no page reload required)
- Email notification to Secretaris and Penningmeester on contributie exclusion toggle

### Changed
- Extracted `RoleFinder` helper from `LettermintWebhook` for reusable role-based user lookup
- RoleFinder uses case-sensitive matching to exclude "Wedstrijdsecretaris" when searching for "Secretaris"

## [31.10.0] - 2026-03-12

### Added
- Credit invoice email template configurable in Finance Settings (E-mail > Creditfacturen)

### Changed
- Credit invoices now stay in "Verstuurd" status after sending (no longer auto-marked as paid)

## [31.9.0] - 2026-03-12

### Added
- Mollie payment details (method, paid-at, dashboard URL, consumer info) extracted and stored when webhook confirms payment
- "Betaalgegevens" section on invoice detail page showing payment method, timestamp, and Mollie Dashboard link
- Per-installment payment method and Mollie Dashboard link in installment timeline table
- Consumer name and IBAN displayed for iDEAL payments
- One-time backfill script (`bin/backfill-mollie-details.php`) to populate payment details for already-paid invoices

## [31.8.1] - 2026-03-12

### Changed
- VOG email templates now use rich text editor (Tiptap) instead of plain textareas
- Backend stores HTML content via `wp_kses_post()` instead of stripping tags with `sanitize_textarea_field()`
- Email sending applies inline styles to HTML templates for email client compatibility
- Legacy plain-text templates are still supported via automatic detection and conversion

## [31.8.0] - 2026-03-12

### Removed
- CardDAV server and all related backend code (server, backends, REST endpoint, WP-CLI command, rewrite rules)
- CalDAV provider class (unused since Google Calendar sync removal in v29.0)
- `sabre/dav` Composer dependency
- CardDAV subtab from Settings > Connections UI
- CardDAV URL API endpoint and frontend method

## [31.7.0] - 2026-03-08

### Changed
- Replaced contact_info repeater with 6 fixed contact fields (email_1, email_2, mobile_1, mobile_2, telephone_1, telephone_2)
- ContactEditModal now uses simple fixed-field form instead of dynamic repeater
- Removed social link types (LinkedIn, Twitter, Bluesky, etc.) from person contact fields
- Removed backward-compatible contact_info array from REST API responses

### Removed
- Legacy contact_info repeater field group from ACF JSON
- normalizeContactInfo utility function

## [31.6.49] - 2026-03-07

### Changed
- Financieel instellingen beheren meerdere rekeningen nu uitsluitend in de `Mollie`-tab, met per rekening een eigen API-sleutel en standaardrekening per factuurtype (`contributie`, `tuchtzaken`, `handmatig`).
- Alleen handmatige facturen tonen nog een rekeningkeuze, en alleen wanneer Mollie actief is en er meerdere bruikbare Mollie-rekeningen zijn.
- Contributie- en tuchtzaakfacturen leggen nu automatisch de ingestelde standaard Mollie-rekening voor hun factuurtype vast.

### Removed
- De oude globale Mollie API-sleutel en legacy `tr_` webhook/payment-flow zijn verwijderd; Mollie werkt nu alleen nog met payment links per geselecteerde rekening.

## [31.6.48] - 2026-03-06

### Fixed
- De rich text editor behoudt nu bestaande regeleindes uit plain-text e-mailsjablonen en invoice body overrides bij het openen/bewerken.

## [31.6.47] - 2026-03-06

### Changed
- De per-factuur override voor `E-mail body` in het aanmaak-/bewerkformulier gebruikt nu ook de rich text editor in plaats van een plain textarea.

## [31.6.46] - 2026-03-06

### Changed
- Factuur-PDF's blijven de juridische naam uit de financiële instellingen gebruiken.
- Overige finance-uitingen zoals factuurmails, herinneringen, de publieke betaalpagina en membership-pass branding gebruiken nu primair `Clubnaam`, met terugval op de juridische naam als `Clubnaam` leeg is.

## [31.6.45] - 2026-03-06

### Changed
- `Standaard e-mail voor gewone facturen` gebruikt nu dezelfde rich text editor als de andere finance e-mailsjablonen.
- Gewone factuurmails accepteren nu HTML-opmaak in de standaard bodytemplate, terwijl bestaande platte-tekstsjablonen automatisch compatibel blijven.

## [31.6.44] - 2026-03-06

### Added
- Factuurdetailpagina ondersteunt nu een expliciete `Verstuur testmail` actie met vrij invulbaar testadres voor concept-, verstuurde en verlopen facturen.

### Changed
- Testverzending van een conceptfactuur gebruikt de bestaande factuurmailer met override-adres en `[TEST]` onderwerp, maar zet de factuur niet op `Verstuurd`.

## [31.6.43] - 2026-03-06

### Changed
- Outbound emails now use a shared branded HTML wrapper with improved spacing, typography, footer treatment, and CTA buttons.
- Finance emails, VOG emails, welcome emails, todo assignment emails, mention notifications, weekly digests, and Lettermint test/verification mails now render inside the same HTML layout while keeping their existing placeholders and business logic intact.

## [31.6.42] - 2026-03-06

### Fixed
- De factuurdetailpagina toont `Ter attentie van` niet langer dubbel wanneer een opgeslagen waarde al met `T.a.v.` begon.

## [31.6.41] - 2026-03-06

### Fixed
- De interne bankrekeningnaam wordt niet langer getoond in de betaalgegevens op facturen of in de factuurdetailweergave.

## [31.6.40] - 2026-03-06

### Changed
- De onderste `Bewerk concept` knop is verwijderd van de factuurdetailpagina; alleen de knop in de header blijft over.

## [31.6.39] - 2026-03-06

### Changed
- Op externe handmatige facturen staan de velden `E-mail` en `CC` nu naast elkaar in plaats van onder elkaar.

## [31.6.38] - 2026-03-06

### Added
- Handmatige externe facturen hebben nu een apart `CC`-veld naast het hoofd-e-mailadres.

### Changed
- Het `CC`-adres wordt niet op de factuur of PDF getoond, maar wordt wel als echte cc-ontvanger meegenomen bij het verzenden van de factuurmail.

## [31.6.37] - 2026-03-06

### Added
- Financieel instellingen ondersteunen nu meerdere bankrekeningen met per rekening een interne naam, tenaamstelling en IBAN.
- Facturen hebben nu een expliciete bankrekeningkeuze; bij nieuwe conceptfacturen wordt standaard de rekening gekozen die aan de actieve betalingsprovider gekoppeld is.

### Changed
- Betaalgegevens op de factuur en in de factuurdetailweergave tonen nu de gekozen bankrekening in plaats van alleen een globale IBAN.
- Rabobank-betaallinks gebruiken nu de op de factuur vastgelegde rekening, zodat providerkoppeling en factuurweergave dezelfde rekening blijven gebruiken.

## [31.6.36] - 2026-03-06

### Changed
- De knop `Bewerk concept` staat nu in de factuurheader bovenaan de detailpagina.
- Op de factuurdetailpagina toont `Ter attentie van` nu alleen de naam, zonder dubbel `T.a.v.`-prefix.
- De twee extra factuurvelden onder de vervaldatum worden nu ook in de factuur-PDF opgenomen.
## [31.6.35] - 2026-03-06

### Added
- Conceptfacturen hebben nu een volledige bewerkmodus waarmee alle invoervelden van de factuur opnieuw aangepast kunnen worden zolang de factuur nog op `Concept` staat.

### Changed
- Nieuwe handmatige facturen en het bewerken van conceptfacturen gebruiken nu hetzelfde conceptformulier, zodat velden en validatie consistent blijven.

## [31.6.34] - 2026-03-06

### Added
- Handmatige externe facturen hebben nu extra velden `Ter attentie van` en `E-mail` naast klantnaam en adres.

### Changed
- Het externe e-mailadres komt nu mee in de factuurweergave en op de PDF.
- Handmatige externe facturen kunnen nu rechtstreeks naar het ingevulde externe e-mailadres worden verzonden.
## [31.6.33] - 2026-03-06

### Changed
- De knop `Ververs uit Sportlink` op de persoon-detailpagina is nu zichtbaar voor gebruikers met `toegangscontrole` (waaronder `Rondo Bestuur`), naast admins.
- De endpoint `POST /rondo/v1/sportlink/sync-individual` accepteert nu eveneens `toegangscontrole` gebruikers, zodat de knop voor Bestuur ook functioneel is.

## [31.6.32] - 2026-03-06

### Changed
- Facturenoverzicht gebruikt nu standaard een actieve statusfilter `Alle niet betaalde`.
- Als die statusfilter wordt weggeklikt (of op `Alle` gezet), worden weer alle facturen getoond.

## [31.6.31] - 2026-03-06

### Changed
- Invoice emails now send to up to two email addresses on the invoice person record, instead of only the first email.
- For minors (<18), invoice emails now also include up to two parent records and send to up to two email addresses per parent when available.
- The same multi-recipient behavior now applies consistently to direct invoice sends, installment emails, and invoice reminders.
- Contact phone numbers that start with `+316` or `06` are now automatically classified as `mobile` during person creation and when saving profile contact details.
- Person profile pages now normalize existing contact data at render time, so previously stored `phone` entries with Dutch mobile numbers are treated as mobile and automatically get a WhatsApp quick link.

## [31.6.30] - 2026-03-05

### Fixed
- Invoice reminder cron now also includes discipline invoices (including legacy discipline invoices) so unpaid discipline invoices receive the same 14/28-day reminder flow as membership invoices.

## [31.6.29] - 2026-03-03

### Fixed
- Removed stale dashboard meetings widget wiring that still triggered requests to `/wp-json/rondo/v1/calendar/today-meetings` after the endpoint had been removed.
- Removed obsolete dashboard meetings customization/default-card entries so users no longer keep a defunct `meetings` card in saved layout settings.

## [31.6.28] - 2026-03-02

### Added
- Todo assignees now automatically receive an email when a task is assigned or reassigned to them.
- Assignment emails use subject format `[Rondo] Nieuwe taak: {titel taak}` and include assigner name, task title, and task description.

## [31.6.27] - 2026-03-02

### Changed
- Person contact type choices now include `email2` so Rondo Sync can persist a second email address (`Email2`) without being dropped by ACF validation.
- Sportlink secondary phone values (`Mobile2`, `Telephone2`) continue to sync as extra `mobile` / `phone` contact rows with label `2`, and are now documented as part of the contact sync contract.
- Contact editing and person detail rendering now treat `email2` as an email contact (mail icon + `mailto:` behavior), consistent with synced Sportlink data.
- vCard export (frontend and backend paths) now includes `email2` entries as email fields.

### Fixed
- Global search email fragment matching now also checks `contact_type = email2`, so members can be found by secondary email addresses synced from Sportlink.

## [31.6.26] - 2026-03-01

### Fixed
- Fixed a regression where KNVB/email search logic was mistakenly injected into `get_current_user()` instead of `global_search()`, causing no results in the global search modal.
- Global search email matching now queries ACF repeater storage keys (`contact_info_%_contact_value`) directly, restoring e-mail search results.

## [31.6.25] - 2026-03-01

### Fixed
- Global search (`/rondo/v1/search`) now correctly finds people by KNVB ID (`knvb-id` and `custom_knvb-id` meta keys).
- Global search now correctly finds people by e-mail address from `contact_info` (ACF repeater e-mail contacts).

## [31.6.24] - 2026-03-01

### Fixed
- Lettermint bounce/complaint follow-up tasks are now deduplicated per mail via `message_id + recipient` (with existing `event_id` dedupe as primary key), preventing multiple todos for the same sent email when providers send retry/follow-up events.

## [31.6.23] - 2026-03-01

### Added
- Lettermint settings now include a dedicated `Verificatiemail` block with separate verification sender fields:
  - `Verificatiemail From e-mailadres`
  - `Verificatiemail From naam`

### Changed
- Verification emails now send with an explicit `From` header resolved from verification sender settings, with fallback to default Lettermint sender settings.

## [31.6.22] - 2026-03-01

### Changed
- Verification-bounce todo notes now hide all Lettermint technical event details (event type, message ID, tag, timestamp, reason, etc.) and show only the actionable contact text template.

## [31.6.21] - 2026-03-01

### Changed
- Verification-bounce follow-up todos now use the requested actionable copy:
  - Title: `Het email adres van {naam} werkt niet meer.`
  - Notes include the full contact request text and ready-to-send message template with resolved `{naam}`, `{firstname}`, and `{email}` values.

## [31.6.20] - 2026-03-01

### Fixed
- Lettermint webhook signature verification now accepts server-normalized header variants and maps them to canonical `X-Lettermint-*` names before SDK verification, fixing missed bounce processing when headers were present but differently keyed.

## [31.6.19] - 2026-03-01

### Fixed
- Lettermint verification mails now send metadata values as strings, matching Lettermint API validation and fixing `422 Unprocessable Content` errors when clicking the verification mail button on bounce tasks.

## [31.6.18] - 2026-03-01

### Added
- Added a new Lettermint verification email flow for bounce follow-up tasks, including a task action that sends a verification email from the todo.
- Added configurable Lettermint verification email subject/body templates in `Instellingen > Koppelingen > Lettermint`.
- Todo API responses now include `lettermint` bounce metadata and an `email_verification` action hint (`can_send`, `recipient`) for the frontend.

### Changed
- Lettermint transport now accepts `X-Rondo-Metadata` headers and forwards sanitized values into Lettermint metadata for webhook correlation.
- Lettermint webhook handling now routes verification-email bounces back to the user who sent the verification email (instead of always Secretaris/admin fallback).

### Fixed
- Verification-email bounces now mark the matched person contact email as inactive (label suffix `(inactief)` and `_rondo_inactive_emails` post meta), and create a follow-up todo for the sender to collect a working address.

## [31.6.17] - 2026-03-01

### Added
- Todo create/edit modals now support assigning a task to another user via a searchable user picker.
- Todo API responses now include assignee data (`assigned_user_id` and `assignee`) for UI display.

### Changed
- Todo visibility now includes tasks you created and tasks assigned to you.
- Todo overview messaging now reflects the new creator+assignee visibility model.

### Fixed
- Dashboard task counters now include assigned tasks (not just self-authored tasks).

## [31.6.16] - 2026-03-01

### Added
- Sidebar menu item `Taken` now shows the number of open tasks using dashboard stats.

### Changed
- Sidebar menu counts are now locale-formatted (`nl-NL`) so larger values (including over 100) remain clearly readable.

## [31.6.15] - 2026-03-01

### Added
- Dashboard `Open taken` card now shows clickable related persons that navigate directly to `/people/{id}`.
- Todo view popover now shows related persons as links to their person detail page.

### Fixed
- Pressing `Esc` now closes the todo popover on the dashboard.

## [31.6.14] - 2026-03-01

### Changed
- People list team display now prefers the direct `team` meta value from the filtered people endpoint (with fallback to legacy work history parsing in the frontend).
- Filtered people endpoint now returns `team_id` directly, reducing frontend dependency on `acf.work_history` for team resolution.

## [31.6.13] - 2026-03-01

### Added
- Added backend support for `orderby=organization` on `/rondo/v1/people/filtered`.

### Changed
- Team column in `/people` is now sortable from the UI and maps to backend organization sorting.

## [31.6.12] - 2026-03-01

### Fixed
- Production birthday sorting bug: `_birthdate` ACF field-key values (e.g. `field_birthdate`) are now ignored as non-date values.
- Birthday sorting/filtering now only uses validated date-formatted meta values and prefers `birthdate` data, with safe fallback to `_birthdate` only when it is an actual date.

## [31.6.11] - 2026-03-01

### Fixed
- People birthday sorting now falls back to both `_birthdate` and `birthdate` post meta, preventing silent fallback to name sorting on datasets that only store one of the two keys.
- Birthday year/month filters now use the same dual-key fallback logic for consistent results across legacy and current data.

## [31.6.10] - 2026-03-01

### Fixed
- Birthday sorting in `/people` now uses full chronological `Y-M-D` ordering instead of partial month/day ordering.
- Birth year and birth month filters now parse both `YYYY-MM-DD` and `YYYYMMDD` values consistently from denormalized `_birthdate` meta.

## [31.6.9] - 2026-03-01

### Fixed
- People list sorting now only enables for columns with supported backend sort fields, preventing invalid `orderby` values from causing unreliable sorting behavior.
- Added a defensive frontend `orderby` fallback so stale/unsupported sort query values resolve safely to `first_name`.

## [31.6.8] - 2026-03-01

### Added
- Added a new `Verjaardag` column to the `/people` ledenoverzicht and made it available in the column settings metadata.

### Changed
- Updated people list default visible columns to include `Verjaardag` between `Team` and `Laatst gewijzigd`.
- Added a new month-based birthday filter (`Verjaardagmaand`) to the `/people` filter dropdown.

### Fixed
- People list preference reset now restores the updated default columns including `Verjaardag`.

## [31.6.7] - 2026-02-28

### Fixed
- Updated public payment CTA copy from "Betalen in {x} termijnen" to "Betaal in {x} termijnen" for installment buttons.

## [31.6.6] - 2026-02-28

### Fixed
- Public payment page now supports a late-season 2-installment fallback when only two payment dates remain (typically March/April), so members can still choose spread payments near season end.
- Plan-selection POST validation now mirrors UI plan availability checks, preventing invalid forged plan submissions when a plan is not currently available.

## [31.6.5] - 2026-02-28

### Added
- Added `bin/person-values.sh`, a remote-safe REST utility to find people and get/set person field values using application password auth (`RONDO_API_URL`, `RONDO_API_USER`, `RONDO_API_PASSWORD`), including automatic `fields`/`acf`/`meta` fallback.

## [31.6.4] - 2026-02-27

### Fixed
- Demo fixture export now includes `rondo_anniversary_milestones`, so imported demo sites keep Jubilarissen milestone configuration used by both the Jubilarissen page and dashboard card.
- Demo import cleanup now also removes `rondo_anniversary_milestones` to avoid stale anniversary settings between imports.

## [31.6.3] - 2026-02-27

### Changed
- Lettermint testmail toont nu duidelijke transportcontext: project-ID en of de route handmatig ge-override is of automatisch via de project default route loopt.

## [31.6.2] - 2026-02-27

### Fixed
- Lettermint verzending gebruikt nu standaard de project default route (geen verplichte `route` parameter meer op `POST /v1/send`), waardoor `422 Invalid route provided` wordt voorkomen.
- Added optional per-message route override via email header `X-Lettermint-Route` (or `X-LM-Route`) for advanced use cases.

## [31.6.1] - 2026-02-27

### Fixed
- Replaced temporary direct Lettermint class includes with a fallback `Rondo\\*` autoloader in theme bootstrap to prevent class-not-found fatals when Composer classmaps are stale.

## [31.6.0] - 2026-02-27

### Added
- Added Lettermint settings for a default `From` email address and `From` name in `Instellingen > Koppelingen > Lettermint`.

### Changed
- Lettermint transport now uses the configured default sender values when a `wp_mail()` call does not provide an explicit `From` header.

## [31.5.1] - 2026-02-27

### Changed
- Simplified Lettermint webhook status UI to a single green check/red cross indicator.
- Moved detailed webhook metadata (project, route ID, webhook ID, secret state) into `Geavanceerde velden`.
- Added direct help links in Lettermint settings for finding Project API tokens and Team API tokens in the Lettermint dashboard.
- Removed the webhook endpoint field from the Lettermint settings UI because endpoint management is fully internal.

## [31.5.0] - 2026-02-27

### Added
- Added project discovery endpoint `GET /wp-json/rondo/v1/lettermint/projects` to list Lettermint projects with resolved default-route metadata for settings UI selection.
- Added a Lettermint project dropdown in `Instellingen > Koppelingen > Lettermint` so admins can explicitly choose which Lettermint project is used for webhook provisioning.

### Changed
- Lettermint webhook creation now resolves the route from the selected project via `GET /v1/projects/{projectId}/routes` and uses that project’s `is_default` route.
- Stored Lettermint project selection (`rondo_lettermint_project_id`) is now reused automatically for future webhook creation calls.
- Multi-project validation errors now include discovered project names to clarify available choices.

## [31.4.0] - 2026-02-27

### Changed
- Lettermint webhook setup now auto-detects a route ID via Team API projects (`default_route_id`) when no route ID is configured.
- Lettermint webhook creation now automatically stores the generated webhook secret from the API response when available.
- Lettermint settings UI no longer requires route ID and webhook secret in the default flow; both moved to optional advanced overrides.

## [31.3.0] - 2026-02-27

### Added
- Added a Lettermint test email action in `Instellingen > Koppelingen > Lettermint`, including a configurable recipient field and inline delivery feedback.
- Added a new admin endpoint `POST /wp-json/rondo/v1/lettermint/test-email` to send a tagged test message through `wp_mail()` and the Lettermint transport.

## [31.2.0] - 2026-02-27

### Added
- Added a new Lettermint settings section under `Instellingen > Koppelingen > Lettermint` with secure fields for project token, team token, route ID, and webhook secret.
- Added a new admin endpoint `POST /wp-json/rondo/v1/lettermint/webhook/create` that provisions a Lettermint webhook through the Team API and stores the resulting webhook metadata in WordPress options.

### Changed
- Extended club config API responses with Lettermint configuration status flags (`has token/secret`) and the resolved webhook URL so the settings UI can safely manage credentials without exposing stored secrets.

## [31.1.0] - 2026-02-27

### Added
- Added native Lettermint transport in Rondo Club by intercepting `wp_mail()` and sending through the Lettermint PHP SDK (including support for HTML/text bodies, CC/BCC/Reply-To, custom headers, tags, metadata, and attachments).
- Added a signed public webhook endpoint at `POST /wp-json/rondo/v1/lettermint/webhook` to process Lettermint delivery events.
- Added automatic follow-up task creation for Secretaris users (fallback: admins) on `message.hard_bounced`, `message.soft_bounced`, and `message.spam_complaint` events.
- Added persistent suppressed-email tracking in WordPress option `rondo_lettermint_suppressed_emails` with event history per recipient.

### Changed
- Theme bootstrap now initializes Lettermint mail transport on all requests and Lettermint webhook handling on REST requests.
- Email delivery configuration now supports Lettermint credentials via constants, environment variables, or options.

## [31.0.21] - 2026-02-27

### Added
- Credit invoice PDFs now render a `CREDIT` watermark using the same style as paid-invoice watermarks.

## [31.0.20] - 2026-02-27

### Fixed
- Credit invoice line amounts now preserve the sign entered by finance users (both positive and negative values), in both draft total preview and backend invoice creation.

## [31.0.19] - 2026-02-27

### Fixed
- Fixed paid-invoice PDF generation crash by passing watermark color as a supported hex string to mPDF watermark rendering.

## [31.0.18] - 2026-02-27

### Changed
- Paid invoice PDFs no longer render the `Betaalgegevens` section.
- Paid `BETAALD` watermark now uses native mPDF watermark color set to the primary club accent color.

## [31.0.17] - 2026-02-27

### Fixed
- Paid invoice PDF watermark now uses native mPDF watermark rendering, so `BETAALD` is applied at 45° with 50% opacity reliably.

## [31.0.16] - 2026-02-27

### Changed
- Paid invoice detail now hides payment links consistently (API + UI), including legacy paid invoices that still had a stored link.
- Paid invoice PDF watermark styling updated to a 45° diagonal `BETAALD` stamp at 50% opacity.

## [31.0.15] - 2026-02-27

### Changed
- When an invoice is marked as `paid`, payment artifacts are now cleared automatically: `payment_link`, payment-provider IDs, and QR code.

## [31.0.14] - 2026-02-27

### Fixed
- Paid invoice detail now shows a `Genereer PDF` action when no PDF exists yet, instead of only a disabled `Download PDF` button.

## [31.0.13] - 2026-02-27

### Changed
- Invoice PDFs now show a large `BETAALD` watermark when invoice status is paid.
- Payment QR codes are now omitted from paid invoice PDFs.

## [31.0.12] - 2026-02-27

### Added
- Added a direct "Markeer als betaald (zonder versturen)" action on draft invoices in invoice detail, with a dedicated confirmation dialog to prevent accidental clicks.

### Changed
- The paid-status confirmation flow now uses a stricter warning message when transitioning from `draft` to `paid` without sending first.

## [31.0.11] - 2026-02-27

### Added
- Added a new finance endpoint `POST /rondo/v1/invoices/{id}/draft-line-items` to append a manual correction line to draft invoices with a positive (surcharge) or negative (discount) amount.
- Added a new "Extra regel toevoegen" action in invoice detail for draft invoices to update totals by adding a correction line.

### Changed
- Draft invoice total recalculation now runs after adding manual correction lines and clears any generated PDF to avoid stale totals.

## [31.0.10] - 2026-02-26

### Changed
- Refactored person meta registration in `PostTypes` to use one shared string-meta list (including `vrijwilliger-sinds` and `team`) while keeping `_exclude_from_contributie` as a separately auth-gated boolean meta field.

## [31.0.9] - 2026-02-26

### Changed
- Registered `person` post meta `vrijwilliger-sinds` for REST read/write access via native WordPress `meta`.
- Person Detail Sportlink card now reads `vrijwilliger-sinds` from `meta` first (with ACF fallback for existing data), so display no longer depends on ACF.

## [31.0.8] - 2026-02-26

### Changed
- Sportlink card now always shows the `Vrijwilliger sinds` row on person detail pages, rendering `-` when no date is available.

## [31.0.7] - 2026-02-26

### Fixed
- Fixed People list sorting when switching to a different column by applying `sort` and `order` URL updates in a single state update, so `Lid sinds` and other columns now sort reliably.

## [31.0.6] - 2026-02-26

### Fixed
- Fixed People column toggling for older saved column preferences by appending newly available columns (including `lid-sinds`) to `column_order`, so enabling them in column settings now immediately shows them.

## [31.0.5] - 2026-02-26

### Fixed
- Sportlink card team display now uses `person.meta.team` as a plain string value (no team-ID lookup), so values like `JO19-2` always render.

## [31.0.4] - 2026-02-26

### Added
- Added new Sportlink-synced person field `vrijwilliger-sinds` (Vrijwilliger sinds), including People list sorting support and display in the Sportlink card on person detail.

### Changed
- Anniversary volunteer start-date resolution now uses the earliest available date from `vrijwilliger-sinds` and `work_history` start dates, and stores that minimum in the volunteer start-date cache.

## [31.0.3] - 2026-02-26

### Added
- Added support to adjust both gezinskorting and instapkorting on sent/unpaid contributiefacturen via `POST /rondo/v1/invoices/{id}/membership-discount`.
- Added a second instapkorting input in invoice detail so both discounts can be edited together.

### Changed
- Membership discount endpoint now accepts `family_discount_percent` and `entry_discount_percent` and recalculates both discount line items before updating totals.

## [31.0.2] - 2026-02-26

### Added
- Added a new finance endpoint `POST /rondo/v1/invoices/{id}/membership-discount` to update family discount percentage on sent/unpaid membership invoices.
- Added an inline "Gezinskorting (%)" action in the invoice detail page for sent/overdue membership invoices.

### Changed
- Membership invoice discount updates now recalculate `line_items` and `total_amount` and clear `pdf_path` to prevent stale PDF totals.

### Fixed
- Prevented unsafe discount changes when installment payment links were already issued or when any installment is already paid.

## [31.0.1] - 2026-02-25

### Added
- Added native WordPress person post meta field `team` (REST-exposed) to store a direct primary team link for sync workflows (e.g. `rondo-sync`) without requiring ACF.

## [31.0.0] - 2026-02-25

### Added
- Added a new `/kaderlijst` roster page using DataTable with grouped age/year/team rendering, persisted snapshot storage in WordPress options, and a manual refresh button that clears query cache before rebuilding.

### Changed
- Updated Kaderlijst structure and ordering to match club expectations: age-group coordinators at the top of each age group, year coordinators at the top of each year block, then team rows.
- Updated Kaderlijst labels and normalization: `Jaargroep` renamed to `Jaarlaag`, `Overig` mapped to `Senioren`, `Mini's` grouped under `JO7` in `Pupillen`, and `AWC ` prefixes removed for `JO` team names.
- Updated intra-team sorting to use explicit role priority order for coaches/staff roles.

### Fixed
- Fixed missing coordinator visibility in Kaderlijst (including `Technisch Coördinator` and `Organisatorisch coördinator` rows) and corrected Junioren/Pupillen coordinator placement.
- Fixed Kaderlijst loading performance and reliability by removing heavy fan-out requests and optimizing roster build behavior.
- Fixed `Invalid time value` crashes on person detail pages by hardening date parsing/formatting across PersonDetail and related cards/components.
- Fixed duplicate work-history roles introduced by repeated Sportlink syncs by deduplicating rows server-side after individual sync.

## [30.11.5] - 2026-02-25

### Changed
- Kaderlijst column label `Jaargroep` is now `Jaarlaag`.
- Team names in Kaderlijst now strip the `AWC ` prefix when the team name contains a `JOxx` pattern.

### Fixed
- Kaderlijst now excludes non-team senior roles except the explicit `Coördinator Senioren` role.

## [30.11.4] - 2026-02-25

### Fixed
- Corrected Kaderlijst age-group inference for coordinator roles without `JOxx` in the role text, so `Coördinator Junioren` and `Coördinator Pupillen` no longer fall back to `Senioren`.
- Corrected Kaderlijst ordering to render per-year blocks as expected: age-group coordinator first, then `JO19` coordinator + `JO19` teams, then `JO17` coordinator + `JO17` teams, etc.

## [30.11.3] - 2026-02-25

### Changed
- Kaderlijst ordering now enforces coordinator hierarchy inside groups: age-group coordinators first, then year-group coordinators, then team-level roles.

### Fixed
- Optimized Kaderlijst loading performance by fetching paginated teams/people in parallel batches and limiting REST payloads to required fields only.

## [30.11.2] - 2026-02-25

### Fixed
- Kaderlijst now maps `Mini's` entries to `JO7` under `Pupillen`.
- Replaced `Overig` labeling in Kaderlijst with `Senioren`.
- Included current coordinator roles without a linked team (such as `Organisatorisch coördinator` and `Technisch Coördinator`) by inferring grouping from role text when needed.

## [30.11.1] - 2026-02-25

### Fixed
- Fixed `/kaderlijst` infinite loading by replacing per-team people fan-out requests with a bulk build from `people.work_history`, reducing request count and preventing stalled loading states.

## [30.11.0] - 2026-02-25

### Added
- New **Kaderlijst** page at `/kaderlijst`, built with the shared DataTable component, to replace static trainer/coaching sheets with a live roster view.
- Roster rows now aggregate active team assignments across all teams, include first name, surname (`infix + last_name`), role, mobile, and email, and allow people to appear multiple times for different roles/teams.
- Nice-to-have filters added for `leeftijdsgroep` and `jaargroep` in the roster toolbar.

### Changed
- Sidebar navigation now includes **Kaderlijst** as a child item under Teams.
- Kaderlijst ordering now follows youth structure from older to younger (`Junioren` JO19→JO12, then `Pupillen` JO11→JO6) with grouped display that suppresses repeated age group/year/team values on consecutive rows.

## [30.10.17] - 2026-02-25

### Added
- New manual finance invoice creation screen (`/financien/facturen/nieuw`) with unified normal/credit workflow, multi-line items, optional member link, customer override data, due-date override, email override, and invoice number preview.
- Finance settings now include a dedicated `E-mail -> Gewone facturen` tab with configurable default subject and body template for manual invoices.

### Changed
- Invoice numbering now uses a shared yearly sequence in `{year}F{0001}` format for all invoice kinds, including credits.
- Invoice API now supports manual invoices (`invoice_type=manual`), optional customer metadata, invoice kind (`normal|credit`), and next-number preview endpoint.
- Sending credit invoices now records a payment-adjustment timestamp and auto-transitions to paid after finalize.
- On `/financien/facturen/nieuw`, replaced the manual `Lid-ID (optioneel)` input with a member name search field that selects and stores the linked `person_id`.
- On `/financien/facturen`, moved `Nieuwe factuur` into the DataTable toolbar so it appears next to the column settings cog.
- New invoice form now pre-fills e-mail subject/body with the configured defaults as editable values, while keeping template variables functional.

### Fixed
- New invoice due date now defaults to 14 days from today.
- Due-date input layout no longer shifts when toggling between `Lid` and `Extern`; it always renders on its own row.
- Added a down chevron to the “PO nummer of andere gegevens toevoegen?” control to make the expandable behavior explicit.
- Fixed a runtime initialization error on `/financien/facturen/nieuw` caused by default email template variables being referenced before initialization.

## [30.10.16] - 2026-02-25

### Fixed
- Switched the app shell to use document-level scrolling on mobile (while keeping fixed-shell scrolling on desktop) to prevent long pages from getting clipped at the bottom.
- Kept global safe-area/mobile bottom spacing in the shared `<main>` container for consistent end-of-page reachability across screens.

## [30.10.15] - 2026-02-25

### Fixed
- Applied a global mobile scroll-end buffer in the shared app layout (`<main>`) so long pages like `/people/jubilarissen`, `/vog`, and other list/detail screens can reliably scroll to the bottom.
- Removed page-specific bottom padding workaround from PersonDetail in favor of the shared layout fix.

## [30.10.14] - 2026-02-25

### Fixed
- Added extra mobile bottom padding on `/people/:id` so the end of PersonDetail content remains reachable above Safari bottom UI and the floating todos button.

## [30.10.13] - 2026-02-25

### Fixed
- Fixed mobile scrolling on person detail pages by making the app shell height account for the WordPress admin bar offset.
- Added `min-h-0` constraints in the main layout flex containers to prevent content clipping and allow full scroll to the end.

## [30.10.12] - 2026-02-24

### Fixed
- Improved anniversaries endpoint performance for volunteer jubilees by batching oldest `work_history_*_start_date` lookup across people instead of per-person ACF repeater reads.
- Prevented `/people/jubilarissen` from hanging during long anniversary queries on larger datasets.

## [30.10.11] - 2026-02-24

### Changed
- Volunteer anniversaries are now calculated from the oldest `work_history.start_date` instead of `lid-sinds`.

## [30.10.10] - 2026-02-24

### Changed
- In **Settings → Beheer → Jubilarissen**, custom milestones now use the same left checkbox interaction as built-in milestones.
- Unchecking a custom milestone checkbox now removes that custom milestone.

## [30.10.9] - 2026-02-24

### Changed
- In **Settings → Beheer → Jubilarissen**, custom milestones now render in the same grid tile style as built-in milestones.
- Custom milestone tiles now include a remove cross (`x`) on the right side.

## [30.10.8] - 2026-02-24

### Added
- Active users endpoint (`GET /rondo/v1/users`) now returns `last_active` per user.
- Last activity tracking for authenticated users (stored in user meta) with 5-minute write throttling.

### Fixed
- Settings → Gebruikers “Actieve gebruikers” table no longer uses an internal vertical scroll cap and grows naturally with content.
- Added “Laatst actief” column to the active users table with `-` fallback when no activity data exists yet.

## [30.10.7] - 2026-02-23

### Added
- Jubilarissen periode-dropdown now includes:
  - `Afgelopen 6 maanden`
  - `Afgelopen 12 maanden`
  - `Afgelopen 18 maanden`

### Changed
- Anniversaries API now supports a backward-looking window via `days_back`.
- Jubilarissen page now supports both future and past period windows.

## [30.10.6] - 2026-02-23

### Fixed
- Clothing member search dropdown is no longer clipped by the card border on `/kleding` (parent card now allows visible overflow).

## [30.10.5] - 2026-02-23

### Fixed
- Clothing member search now uses server-side search instead of loading all people via `/people`.
- Search dropdown now activates from 3 typed characters and shows a guidance message below that threshold.
- Selected member details are fetched only after selection, reducing initial load and improving search responsiveness.

## [30.10.4] - 2026-02-23

### Changed
- Clothing handout/return flow on `/kleding` redesigned to be member-first:
  - First search/select a member.
  - Then show member card with name, photo, team, and currently assigned clothing.
  - Existing assigned items now include direct `Retourneren` actions.
  - New handout now starts from `Nieuw item uitgeven`, then item + size selection.

### Fixed
- Reworked member search selector on clothing page to use a clickable filtered dropdown for reliable selection performance.
- Team display is now resolved for the selected member using entity lookup.

## [30.10.3] - 2026-02-23

### Fixed
- Replaced the clothing member picker input with a proper searchable selector, so `Selecteer lid (typ om te zoeken)` now reliably sets the selected member.
- Transaction form now enforces item sizes:
  - `Maat` is a dropdown populated from the selected item's configured `available_sizes`.
  - Maat selection is reset automatically when switching to an item that doesn't include the previously selected size.
- Backend now validates transaction size against the selected item's configured sizes and rejects invalid sizes.

## [30.10.2] - 2026-02-23

### Changed
- Kledingpagina tabs aangepast op basis van feedback:
  - `Uitgifte / inname registreren` staat weer op de eerste tab (`Overzicht`).
  - `Transacties` tab bevat nu alleen transactielijst + CSV export.
- Conditie-opties voor kledingtransacties vertaald naar Nederlands:
  - `Nieuw` (default)
  - `Goed`
  - `Redelijk`

### Fixed
- Het `Regels` blok op `/kleding` wordt nu niet getoond als eligibility is uitgeschakeld.
- Bij uitgeschakelde eligibility verdwijnen seizoensinvoer en eligibility-gerelateerde invoervelden volledig uit het transactiesformulier.

## [30.10.1] - 2026-02-23

### Added
- New `Instellingen → Kleding` settings tab for clothing managers with:
  - Eligibility toggle (on/off)
  - Cooldown seasons field
  - Current season field

### Changed
- Clothing page (`/kleding`) now uses 3 tabs:
  - `Overzicht`
  - `Items` (includes item create form)
  - `Transacties` (includes transaction form, transaction table, CSV export)
- Eligibility settings were removed from `/kleding` and moved to `Instellingen → Kleding`.
- When eligibility is disabled, related rule fields are hidden in settings and override input is disabled in transaction form.

### Fixed
- Clothing settings API now supports `eligibility_enabled` to fully bypass eligibility checks when turned off.

## [30.10.0] - 2026-02-23

### Added
- New clothing management backend module with:
  - `rondo_clothing_item` CPT for clothing catalog items.
  - `rondo_clothing_txn` CPT for handout/return transactions.
  - `clothing_category` taxonomy.
  - New role `rondo_clothing_manager` and capability `manage_clothing`.
  - New REST API endpoints under `/rondo/v1/clothing/*` for items, transactions, person profile, overview, export, and settings.
- New frontend page `/kleding` with inventory metrics, item management, transaction registration, CSV export, and eligibility settings.
- New `Kleding` tab on member detail pages showing eligibility, current items, history, and outstanding deposit.
- Developer documentation for clothing feature and API in the docs site.

### Changed
- Current-user API (`GET /rondo/v1/user/me`) now returns `can_access_clothing`.
- Access control now includes clothing post types and hides clothing data from users without `manage_clothing`.

## [30.9.18] - 2026-02-23

### Changed
- Jubilarissen page now defaults to a **6-month** lookahead instead of 3 months.
- Added period dropdown on Jubilarissen page with selectable windows: **3, 6, 9, 12 months**.

## [30.9.17] - 2026-02-23

### Added
- New **Jubilarissen** page under **Leden** (`/people/jubilarissen`) with:
  - fixed 3-month lookahead window
  - filters for `Alle`, `Leden`, and `Vrijwilligers`
  - direct links to member detail pages
- New sidebar navigation item **Jubilarissen** indented under **Leden**.

## [30.9.16] - 2026-02-23

### Added
- New admin settings UI for anniversaries at **Settings → Beheer → Jubilarissen**.
- Milestone editor for both categories:
  - Member jubilees
  - Volunteer jubilees
- Support for adding and removing custom milestones from the UI (whole and half years).

### Changed
- Anniversary milestone settings are now manageable fully in the app UI (no API client/manual call needed).

## [30.9.15] - 2026-02-23

### Added
- New anniversaries (jubilarissen) backend API endpoints:
  - `GET /rondo/v1/anniversaries` for upcoming anniversaries.
  - `GET/POST /rondo/v1/anniversaries/settings` for milestone configuration.
- New dashboard card: `Jubilarissen`, including dashboard customization support (show/hide/order).
- Developer docs page for the anniversaries feature and API.

### Changed
- Dashboard summary endpoint now includes `upcoming_anniversaries`.
- Anniversary calculation now supports Dutch half-year milestones (for example `12,5 jaar`) and uses `lid-sinds` as the canonical start date.
- Added configurable default milestone sets for member and volunteer anniversaries.

## [30.9.14] - 2026-02-23

### Changed
- Public membership pass page role selection now requires exactly one active role when multiple roles are available:
  - Removed the implicit "all roles/functions" option.
  - Replaced dropdown with radio options.
  - Wallet actions stay unavailable until one role is selected.
- Team label `Verenigingsbreed` is now normalized to `Vereniging` in wallet role labels and generated pass content.
- Google Wallet object payload now includes:
  - `textModulesData`: `FUNCTIE`, `TEAM`, optional `KNVB ID`, and `SEIZOEN`
  - `barcode.alternateText` as empty string
  - `hexBackgroundColor` derived from accent settings (fallback `#006935`)
  - `logo.contentDescription` localized in Dutch

## [30.9.13] - 2026-02-23

### Changed
- Public membership pass page now uses a local Dutch Apple Wallet badge SVG (`NL_Add_to_Apple_Wallet_RGB_101921.svg`) for the Add to Apple Wallet button instead of the custom text button.

## [30.9.12] - 2026-02-23

### Fixed
- Google Wallet club logo now uses a generated padded PNG variant (transparent margin on all sides) to prevent crest clipping in wallet card previews.

## [30.9.11] - 2026-02-23

### Changed
- Public membership pass page now uses a local Dutch Google Wallet badge SVG (`nl_add_to_google_wallet_add-wallet-badge.svg`) for the Add to Google Wallet button instead of the external hosted image.

## [30.9.10] - 2026-02-23

### Changed
- Google Wallet membership pass now sets `subheader` to member type (`Bondslid` or `Verenigingslid`) so it appears above the member name.
- Google Wallet pass data section now uses two text modules matching the requested layout:
  - `FUNCTIE` (`id: functie`)
  - `TEAM` (`id: team`)
- Removed the extra `Seizoen` text module from Google Wallet pass details to keep the card data compact.

## [30.9.9] - 2026-02-23

### Fixed
- Google Wallet membership pass layout now uses the club logo as a standard wallet logo (instead of a large hero image), removing the oversized crest panel.
- Google Wallet pass top row now shows the club name as `cardTitle` while keeping the member name in the main header to avoid duplicate names.
- Existing Google Wallet objects are now fully updated via `update` (not `patch`) so old hero-image styling is replaced.

## [30.9.8] - 2026-02-23

### Fixed
- Sidebar `Tuchtzaken` badge now uses the WordPress REST total count header (`X-WP-Total`) instead of the loaded page length, so counts above 100 display correctly.

## [30.9.7] - 2026-02-23

### Added
- Demo fixture export now includes membership pass wallet configuration keys (`rondo_membership_pass_*`) using portable demo-safe values.

### Changed
- Demo fixture export now includes the newer finance configuration used by the finance dashboard and reminder flows, including invoice reminder template keys.
- Demo data docs were updated to document finance and membership pass settings coverage in fixtures.

### Fixed
- `wp rondo demo import --clean` now also removes `rondo_membership_pass_%` options to prevent stale wallet config from leaking between demo imports.

## [30.9.6] - 2026-02-23

### Changed
- Updated global heading typography:
  - `h1`/`h2` use Montserrat with stronger title weight by default.
  - Brand-gradient heading style is applied to `h1.text-brand-gradient`, `h2.text-brand-gradient`, and `.brand-heading`.
  - Added `.heading-plain` opt-out utility for headings that should remain non-gradient.
- Refreshed the shared `.card` component style to match the current website design:
  - Light background (`#F2F7FA`), subtle border, stronger shadow, and gradient top accent line.
  - Hover state now uses a slightly darker surface and elevated shadow.
  - Dark mode cards keep existing dark surface behavior.

## [30.9.5] - 2026-02-23

### Changed
- Updated copy on the public membership pass page:
  - Added intro text under `Digitale ledenpas`.
  - Changed `Voeg toe aan Wallet` to `Voeg de ledenpas toe aan je wallet!`.
  - Changed `Rol/functie op pas` label to a clearer question.
- Increased spacing below the wallet section heading and below the role dropdown for improved readability.
- Wallet action buttons are now device-aware on the public pass page:
  - iOS devices show Apple Wallet only.
  - Android devices show Google Wallet only.
  - Other devices continue showing both options.

## [30.9.4] - 2026-02-23

### Fixed
- `Lidpas Scanner` menu item is now consistently hidden on desktop for all users, including admins.

## [30.9.3] - 2026-02-23

### Changed
- Settings page layout now uses full available width to improve usability for larger role/permissions screens.

## [30.9.2] - 2026-02-23

### Changed
- `Lidpas Scanner` menu item is now hidden on desktop and shown only in the mobile sidebar.

## [30.9.1] - 2026-02-23

### Fixed
- Google Wallet object payload now includes required top-level `header`, fixing Android error: `header must be set` (`invalidResource`).

## [30.9.0] - 2026-02-23

### Added
- New `Wallets` subtab under **Settings → Koppelingen** for Apple/Google wallet pass configuration.

### Changed
- Wallet pass settings moved out of **Financieel** and into **Koppelingen**.
- `Lidpassen` labels in the settings UI are renamed to `Wallets`.
- Updated the Info tab product description text to reflect Rondo Club (removed legacy CRM copy).

## [30.8.2] - 2026-02-23

### Changed
- Added more spacing between the role/function selector and wallet buttons on the public membership pass page.
- Public membership pass page now uses the configured club logo as favicon (including Apple touch icon).

## [30.8.1] - 2026-02-23

### Fixed
- Membership pass tier selection now depends on `type-lid` (not KNVB ID presence), so `Verenigingslid` remains `Verenigingslid` even when a KNVB ID exists.
- KNVB ID row/field is now shown only for `Bondslid` passes and hidden for `Verenigingslid` passes.

## [30.8.0] - 2026-02-23

### Added
- Membership passes now support a second eligibility tier for `Verenigingslid` members without a KNVB ID.
- One-time v2 backfill (`rondo_membership_pass_backfill_v2_done`) to generate pass URLs for newly eligible members.

### Changed
- Pass label now uses member tier naming (`Bondslid` / `BONDSLID` and `Verenigingslid` / `VERENIGINGSLID`) instead of generic `Lid` / `LID`.
- Public `/lidpas/{token}` page now accepts eligible non-KNVB members and hides KNVB row when no KNVB ID exists.
- Apple pass now omits the KNVB ID field when no KNVB ID is present.
- Google pass generation no longer requires KNVB ID when member is otherwise eligible.

## [30.7.4] - 2026-02-23

### Changed
- Swapped field order on Apple Wallet membership pass card so `FUNCTIES` appears before `KNVB ID`.

## [30.7.3] - 2026-02-23

### Changed
- Scanner invalid-state card now shows the red helper text `Geen lid meer` directly below `Ongeldige ledenpas`.

## [30.7.2] - 2026-02-23

### Changed
- Simplified `Lidpas Scanner` UI to camera-only flow by removing the top intro card and hidden manual token section.
- Scanner result now prominently shows member photo + name for identity check.
- Scanner result heading now reflects membership validity: `Geldige ledenpas` (green) for active, `Ongeldige ledenpas` (red) for non-active.

### Fixed
- Membership pass verify response now includes KNVB ID reliably for scanner output (`knvb_id` plus compatibility alias `knvb-id`).

## [30.7.1] - 2026-02-23

### Fixed
- Added a JS-based QR scan fallback (`jsQR`) for browsers without `BarcodeDetector` support (notably iOS Chrome), so camera scanning remains available outside Safari.

## [30.7.0] - 2026-02-22

### Added
- New in-app `Lidpas Scanner` page with camera QR scanning (where browser-supported) and manual token verification fallback
- Scanner verification result view with member and pass status details
- New role `Rondo Toegangscontrole` with dedicated capability `toegangscontrole`

### Changed
- Scanner route and sidebar navigation are now capability-gated behind `toegangscontrole`
- Current user REST payload now includes `can_access_toegangscontrole`
- `Rondo Bestuur` role now includes `toegangscontrole` capability
- Capability sync now auto-adds `Rondo Toegangscontrole` role when `Rondo Bestuur` is assigned

## [30.6.0] - 2026-02-22

### Added
- Person detail header now shows a membership pass quick link (card icon) next to social/Sportlink/Freescout links when a member has a pass URL

## [30.5.1] - 2026-02-22

### Changed
- Added extra spacing under the "Voeg toe aan Wallet" heading on the public membership pass page
- Increased vertical spacing between Apple and Google wallet buttons on mobile

## [30.5.0] - 2026-02-22

### Added
- Role/function selector on the public `/lidpas/{token}` page for members with multiple active roles

### Changed
- Apple Wallet pass generation now supports a selected role and shows only that team/function when chosen
- Google Wallet pass generation now supports a selected role and uses role-specific object IDs to allow separate passes per selected role

## [30.4.4] - 2026-02-22

### Changed
- Aligned Apple and Google Wallet badges on the public membership pass page to a consistent height and baseline
- Improved wallet badge layout responsiveness for small screens with a stacked mobile layout

## [30.4.3] - 2026-02-22

### Changed
- Updated public membership pass page wallet CTAs to badge-style buttons
- Google Wallet CTA now uses the official Google-hosted Add to Google Wallet badge asset
- Apple Wallet CTA now uses a dedicated Add to Apple Wallet badge treatment for stronger platform consistency

## [30.4.2] - 2026-02-22

### Changed
- Membership pass display name now includes `infix` (tussenvoegsel) for Apple and Google Wallet passes
- Membership pass content now aggregates all active team/commissie links instead of only the first active work-history record
- Membership pass content now includes active functies from work history
- Public `/lidpas/{token}` landing page now shows full member name with infix

## [30.4.1] - 2026-02-22

### Added
- In-app help popup in Finance Settings → Lidpassen with step-by-step setup instructions for Google Wallet and Apple Wallet
- Guidance in popup covers where to obtain Google service-account JSON, Google Issuer ID, Apple `.p12`, Apple Team ID, and Pass Type Identifier

## [30.4.0] - 2026-02-22

### Added
- New Finance Settings tab: **Lidpassen** for Apple/Google Wallet configuration
- Upload-based credentials for membership passes (Apple `.p12` certificate and Google service-account `.json`) stored as media attachment IDs
- Support for `.p12` and `.json` uploads for financieel/admin users
- New finance settings fields for Apple pass identifiers and Google Wallet issuer/class configuration

### Changed
- Membership pass generators now resolve uploaded media files (attachment IDs) instead of requiring path-based configuration

## [30.3.0] - 2026-02-22

### Added
- Public membership pass landing page at `/lidpas/{token}` with wallet actions for Apple and Google
- Per-person pass token + URL storage in post meta (`_membership_pass_token`, `_membership_pass_url`) for members with KNVB ID
- Automatic pass URL generation/update on person save and ACF save
- `MembershipPassApple` class for Apple Wallet `.pkpass` generation
- `MembershipPassGoogle` class for Google Wallet object creation and Add-to-Wallet URL generation
- `GET /rondo/v1/membership-passes/people/{person_id}/landing-url` endpoint to retrieve ensured landing URLs
- `membership_pass_url` added to person REST responses

## [30.2.0] - 2026-02-22

### Added
- Membership pass QR token service with signed JWT issuance (`GET /rondo/v1/membership-passes/people/{person_id}/qr-token`)
- Membership pass scanner verification endpoint (`POST /rondo/v1/membership-passes/verify`) with token validation and member status response
- Frontend API client helpers for issuing and verifying membership pass QR tokens

## [30.1.0] - 2026-02-22

### Added
- Automatic reminder emails for membership invoices where member hasn't selected a payment plan (first reminder at 2 weeks, second at 4 weeks with BCC to treasurer)
- Configurable email templates for invoice reminders in Finance Settings > E-mail > Factuurherinneringen

## [30.0.0] - 2026-02-20

### Added
- Sidebar avatar: users with a linked Sportlink person see their profile photo in the sidebar
- Default avatar icon (User icon) for users without a linked person or photo
- User name displayed in sidebar footer next to avatar
- `linked_person_photo` field added to GET /rondo/v1/user/me response

## [29.4.0] - 2026-02-20

### Added
- In-app Profile page with Sportlink identity display and password change form
- POST /rondo/v1/user/password endpoint for in-app password management
- GET /rondo/v1/user/me now returns linked_person_name and active_functies
- Sidebar UserMenu links to in-app profile instead of wp-admin for non-admin users

## [29.3.0] - 2026-02-20

### Added
- Automatic capability sync: user roles are kept in sync with Sportlink Functies during rondo-sync runs (grant and revoke)
- Manual override support: admin-granted roles survive automatic sync
- Administrator guard: administrator users are never modified by capability sync
- On-demand "Sync nu uitvoeren" button in Functies settings to re-apply mapping
- rondo-sync capability sync step integrated into functions pipeline as Step 5

## [29.2.0] - 2026-02-20

### Added
- User provisioning: admin can create WordPress accounts from person records
- Branded welcome email with 7-day password-set link
- Bidirectional person-user linking (person stores user ID, user stores person ID)
- KNVB ID stored on user meta for sync dedup
- Idempotent provisioning (re-trigger is a safe no-op)
- AccountCard on person detail showing provisioning status
- Welkomstmail settings subtab for customizing welcome email template
- Provisioning REST endpoints (POST provision, GET/POST settings)
- Enhanced users list with linked person info
- Enhanced person REST response with linked_user_id and welcome_email_sent_at

## [29.1.0] - 2026-02-20

### Added
- Functie-to-Role mapping configuration: admin can configure which Sportlink Functies (job titles) grant which Rondo WordPress roles via a checkbox matrix in Settings > Beheer > Functies
- `FunctieCapabilityMap` PHP class with `get_map()`, `update_map()`, `get_roles_for_functie()` static methods
- REST API endpoints `GET/POST /rondo/v1/functie-capability-map` (admin only) for reading and persisting the mapping

## [29.0.0] - 2026-02-20

### Added
- CSV export on People, VOG, and Contributie list pages (semicolon delimiter, UTF-8 BOM for Dutch Excel)

### Changed
- Email delivery switched from Gravity SMTP/Postmark (US) to Lettermint (EU) for European data sovereignty
- Google OAuth simplified to Sheets-only scope (removed Contacts and Calendar scopes)
- GoogleOAuth namespace changed from `Rondo\Calendar` to `Rondo\Sheets`
- Email FROM addresses use root domain extraction for Lettermint-compatible verified domain

### Removed
- Google Contacts sync (5 PHP classes, REST endpoints, WP-CLI commands, cron hooks)
- Google Calendar sync (4 PHP classes, REST endpoints, WP-CLI commands, cron hooks)
- Gravatar REST endpoint and frontend integration
- Settings Connections UI for Calendar and Contacts (now only CardDAV and API-toegang)
- ~1,700 lines of dead frontend code from Settings, API client, and hooks

## [28.1.0] - 2026-02-19

### Added
- Invoice type filter on Facturen page (Contributie / Tuchtrecht)
- Payment plan filter on Facturen page (Volledig / 3 termijnen / 8 termijnen)
- Type badge column in Facturen list showing invoice type at a glance
- Installment timeline card on invoice detail page showing per-installment progress
- Installment plan and payment plan fields in invoice API responses
- Invoice type and installment plan fields in invoice list API response

### Changed
- Refactored invoice list API meta_query to support composable filters (status + type + payment_plan + person_id)

## [28.0.0] - 2026-02-19

### Added
- Bulk membership fee invoice creation via async WP-Cron batching (50 invoices per batch)
- Single-member membership invoice creation from person detail Financieel card
- Billing method toggle (Nikki/Rondo) per season in Contributie Instellingen
- Installment plan 3/8 enable/disable per season in Contributie Instellingen
- Public payment page respects installment plan toggle settings
- Progress indicator for bulk invoice creation with automatic 2-second polling

### Changed
- Nikki columns hidden in ContributieList when billing method is set to Rondo

## [27.4.0] - 2026-02-19

### Added
- Installment email scheduler: daily cron sweeper sends installment payment emails on the 25th of each scheduled month
- Overdue reminder system: automatic reminder emails at 14 and 21 days past due, second reminder BCCs treasurer
- Configurable email templates for installment payments, first reminder, and second reminder in Finance Settings
- Installment due dates now stored at plan selection time for sweeper-friendly scheduling
- InstallmentEmailSender class for installment-specific email composition with fresh Mollie payment links

## [27.3.0] - 2026-02-19

### Added
- Installment payment service (`InstallmentPaymentService`) for shared Mollie payment creation — extracted from `PublicPaymentPage` (DRY)
- Dual-path Mollie webhook: installment reverse-lookup (`_mollie_pid_{id}`) runs first; legacy `_mollie_payment_id` lookup preserved as fallback
- Automatic next-installment payment creation after each installment is confirmed by Mollie webhook
- All-paid check — invoice transitions to `rondo_paid` only when every installment is confirmed (idempotent)

## [27.2.0] - 2026-02-18

### Added
- Public payment landing page at /betaling/{token} for membership fee invoices
- Members can view invoice details and select payment plan (full, 3 or 8 installments) without logging in
- Mollie payment creation for installment payments with per-installment admin fee
- Mobile-friendly standalone HTML page with touch-friendly buttons (48px min-height)

## [27.1.2] - 2026-02-18

### Added
- Configurable administration fee (administratiekosten) for discipline case invoices

## [27.1.1] - 2026-02-18

### Changed
- Reset button in test mode renamed from 'Reset betaalstatus (test)' to 'Reset factuur (test)'
- Invoice detail header no longer shows duplicate member name (already shown in Lid card)
- Invoice email tuchtzaken list upgraded from `<ul>` to HTML `<table>` with Datum, Wedstrijd, Kaart, Bedrag columns
- Kaart column shows Geel/Rood based on charge codes, with ' en schorsing' for uitsluiting sanctions

## [27.1.0] - 2026-02-18

### Changed
- Invoice emails now sent as HTML instead of plain text
- QR code embedded inline in email body via CID (no longer a separate attachment)
- Payment link rendered as clickable HTML anchor in emails
- Discipline cases list rendered as HTML unordered list in emails
- Default email template updated to clean HTML with inline styles
- Email template editor upgraded from plain textarea to Tiptap rich text editor
- Email settings header renamed to "Template e-mail voor boetes"

### Added
- `{qr_code}` template variable for inline QR code image in emails
- Variable usage help text in email template settings

## [27.0.0] - 2026-02-18

### Added
- Mollie payment provider integration for discipline case invoices
- Mollie API key storage with sodium encryption (key never exposed via REST API)
- Mollie payment link creation via Payments API with automatic checkout URL storage
- Mollie webhook endpoint for automatic invoice status updates on payment confirmation
- Payment provider routing: invoices route to Mollie or Rabobank based on configured provider
- Finance Settings: Mollie tab with masked API key input and test/live environment badge
- Finance Settings: payment provider selector (Rabobank / Mollie) in Betaling tab

## [26.1.0] - 2026-02-16

### Added
- Club branding settings: logo upload and accent color in Finance Settings
- Invoice PDFs now use club's own logo and accent color instead of Rondo branding

## [26.0.0] - 2026-02-16

### Added
- Discipline case invoicing system with full invoice lifecycle management
- Finance settings page for club details, bank account, payment terms, and email template
- Invoice creation from discipline cases with automatic numbering (format: 2026T001)
- PDF invoice generation using mPDF with club branding and payment details
- Rabobank betaalverzoek payment link integration via OAuth 2.0
- Email delivery with configurable template and PDF attachment
- Facturen page with sortable invoice list and status filters
- Invoice detail view with send, mark paid, resend, and PDF download actions
- Invoice history on member profile page with links to detail view
- Finance section in sidebar navigation with Contributie, Facturen, and Instellingen

## [25.2.0] - 2026-02-15

### Removed
- Former members card from Commissie detail page
- Sponsors/investors functionality from Commissie detail page and edit modal

## [25.1.3] - 2026-02-14

### Fixed
- Primary buttons unreadable in dark mode — now use electric-cyan background with dark text for proper contrast

## [25.1.2] - 2026-02-14

### Changed
- Feedback page filters (type, status, project) changed from segmented button groups to compact dropdown selects

## [25.1.1] - 2026-02-14

### Changed
- Reorder dashboard stats widgets: Totaal leden, Vrijwilligers, Teams, VOG Status, Tuchtzaken

### Fixed
- Feedback page filters (status, type, project) now persist in the URL, surviving page refresh and back navigation

## [25.1.0] - 2026-02-14

### Added
- "In Review" status filter on Feedback page
- Project filter on Feedback page (Rondo Club, Rondo Sync, Website)
- "Binnenkort" tab on /vog page showing volunteers whose VOG expires within 30 days
- `vog_expiring_within_days` filter parameter on filtered people API endpoint
- Sportlink fields (KNVB ID, Type lid, Leeftijdsgroep, Lid sinds, Datum foto, Datum VOG, Is ouder, Huidig vrijwilliger, Financiële blokkade, FreeScout ID) available as column options on the /people page
- Show feedback ID in feedback list and admin feedback management table

### Changed
- Replace "In afwachting" stats card on dashboard with "Vrijwilligers" count card
- Dashboard birthday card now shows all of today's birthdays even when there are more than 5

### Removed
- Remove "Openstaand" (awaiting todos) dashboard card from customizable cards

## [25.0.1] - 2026-02-14

### Fixed
- Exclude former members (oud-leden) from "Komende herinneringen" on dashboard and in email digests

## [25.0.0] - 2026-02-14

### Added
- Autonomous feedback agent with PR workflow (`bin/get-feedback.sh`)
- Agent creates GitHub PRs instead of deploying directly
- `needs_info` feedback status for agent follow-up questions
- Feedback comments system (`rondo_feedback_comment` comment type)
- REST endpoints: `GET/POST /rondo/v1/feedback/{id}/comments`
- Agent-to-user conversation thread on FeedbackDetail page
- Reply form on `needs_info` feedback (auto-transitions to `approved` on reply)
- `pr_url` and `agent_branch` meta fields on feedback REST API
- PR link display on FeedbackDetail and FeedbackManagement pages
- "Waiting for your response" banner on `needs_info` feedback
- Idle-mode code optimization (`--optimize` flag)
- Optimization file tracker (`logs/optimization-tracker.json`)
- Agent prompt at `.claude/agent-prompt.md`
- Optimization prompt at `.claude/optimize-prompt.md`
- launchd plist template for Mac Mini scheduling
- Developer docs for feedback agent system

### Changed
- `get-feedback.sh` rewritten with PR workflow, branch management, and crash recovery
- Feedback status set to `in_progress` before Claude runs (prevents re-pickup)
- Crash cleanup resets feedback status and returns to main branch
- Branch cleanup after each run (merged `feedback/*` and `optimize/*` branches)

## [24.1.0] - 2026-02-13

### Removed
- Removed `person_label` and `team_label` taxonomy registrations and all database data
- Removed `commissie_label` taxonomy registration and database data
- Removed Settings/Labels management page from frontend
- Removed BulkLabelsModal component and label bulk actions from all list views
- Removed label columns, badges, and filters from PeopleList, TeamsList, CommissiesList
- Removed label add/remove controls from PersonDetail
- Removed all label-related API client methods (12 methods)
- Removed `date_type` field from reminders and iCal birthday data
- Removed `CATEGORIES` line from iCal birthday events
- Removed deprecated `RONDO_Dates_CLI_Command` WP-CLI class
- Removed deprecated `migrate_birthdates` and `update_date_references` WP-CLI commands
- Removed residual `important_date` references from route map, REST API, and CLI
- Removed teams and commissies bulk-update endpoints (were labels-only)

### Changed
- Updated email notification wording from "important dates" to "birthdays"
- Updated CLI reminder messages to reflect birthday-only system
- Simplified people bulk-update endpoint (organization_id only)
- Updated AGENTS.md and developer docs to reflect simplified data model

## [24.0.0] - 2026-02-12

### Added
- Demo data pipeline: `wp rondo demo export` creates anonymized fixture from production data
- Demo data pipeline: `wp rondo demo import [--clean]` loads fixture into any WordPress instance
- Dutch fake data generator (names with infixes, addresses, phone numbers, emails)
- Date-shifting on import so demo data always looks current relative to today
- Data anonymization: fake names, emails, phones, addresses replace real PII
- Weighted fake financial amounts for realistic fee patterns
- Season-aware date shifting for fee configs and discipline case seasons
- Demo fixture file (`fixtures/demo-fixture.json`) committed for portable demo environments
- Demo site banner ("DEMO OMGEVING") distinguishes demo from production
- `bin/deploy-demo.sh` script for deploying to demo.rondo.club

### Removed
- Photos and avatars stripped from demo fixture (photos are identity, not anonymizable)

## [23.2.1] - 2026-02-10

### Changed
- Move VOG settings from Settings > Admin > VOG into the VOG page itself as an admin-only Instellingen tab
- VOG page now uses tabbed layout matching the Contributie page pattern (Overzicht + Instellingen)
- Non-admin users only see the Overzicht tab on the VOG page

### Removed
- VOG subtab from Settings Admin section (all VOG state, effects, handlers, and component removed)

## [23.2.0] - 2026-02-09

### Added
- Former member fee calculation logic: eligible former members appear in contributie list
- `is_former_member_in_season()` method checks if former member qualifies for season (lid-sinds before season end)
- Former members use normal pro-rata based on lid-sinds (leaving doesn't affect fee)
- Former member exclusion from fee forecast (won't be members next season)
- Family discount calculation excludes ineligible former members from family groups
- `is_former_member` field in fee API responses (`/rondo/v1/fees`, `/rondo/v1/fees/person/{id}`)
- Fee cache invalidation on `former_member` field changes
- Former member season eligibility diagnostics in `get_calculation_status()`
- Google Sheets export applies former member fee rules
- Contributie Logic section in developer documentation (`features/former-members.md`)

## [23.1.0] - 2026-02-09

### Added
- "Toon oud-leden" toggle in People list filter dropdown to show former members
- "Oud-lid" badge visual indicator for former members in People list rows
- "Oud-lid" badge in global search results for former members
- `include_former` parameter on `/rondo/v1/people/filtered` endpoint (1=include, empty=exclude)
- `former_member` boolean field in filtered people response
- `former_member` field in `format_person_summary()` (affects search, dashboard, all person summaries)
- Reduced opacity (60%) styling for former member rows in People list
- Former member filter state persisted in URL (`?oudLeden=1`)
- Former member toggle counted in active filters badge
- Export to Google Sheets includes former members when toggle is active
- Developer documentation for former member system (`features/former-members.md`)

## [22.0.0] - 2026-02-09

### Added
- Tailwind CSS v4 with CSS-first @theme configuration and OKLCH color space brand tokens
- Brand color palette: electric-cyan, bright-cobalt, deep-midnight, obsidian
- Montserrat font for headings via @fontsource/montserrat (weights 600, 700)
- Cyan-to-cobalt gradient utilities (bg-brand-gradient, text-brand-gradient)
- Gradient text treatment on page headings and section titles
- Primary gradient buttons (cyan → cobalt) with hover lift effect
- Glass button variant with transparent background
- Card components with 3px gradient top border
- Input/textarea focus states with electric-cyan border and cyan glow ring
- Rondo logo integrated as favicon, login page logo, and sidebar brand mark
- PWA icon generation script using Rondo logo source

### Changed
- Migrated from Tailwind CSS v3.4 to v4 (clean break, no backward compatibility)
- Dark mode adapted to use brand colors (preserved, not removed)
- PWA manifest theme-color updated to electric-cyan (#0891B2)
- Login page restyled with brand gradient and Rondo logo
- Hover transitions standardized to 200ms ease-in-out with translateY(-2px) lift
- useTheme hook simplified (dark mode toggle only, no dynamic color injection)

### Removed
- Dynamic accent color system (CSS variable injection, accent-* scale, data-accent attributes)
- react-colorful color picker dependency
- Color picker UI from Settings page
- ClubConfig accent_color WordPress option and REST API field
- Dead REST API theme endpoints (/rondo/v1/config accent_color field)
- Contact import feature (vCard and Google CSV file upload) - replaced by live Google Contacts API sync
- User approval system
- how_we_met and met_date person fields

## [21.1.0] - 2026-02-09

### Added
- Configurable family discount: admin can set second child and third child discount percentages per season
- Family discount configuration stored per season in WordPress options with fallback to defaults (25%/50%)
- FamilyDiscountSection component in fee category settings UI
- REST API validation for family discount percentages (0-100 range, warning if 2nd >= 3rd)
- Configurable matching rules: each fee category can specify matching teams (by ID) and matching werkfuncties
- Admin UI for selecting teams and werkfuncties per fee category in Settings
- GET /rondo/v1/werkfuncties/available endpoint for listing distinct werkfunctie values
- Auto-migration: existing 'recreant' categories pre-populated with recreational team IDs, 'donateur' with Donateur werkfunctie

### Changed
- `get_family_discount_rate()` reads from per-season config instead of returning hardcoded values
- GET/POST `/rondo/v1/membership-fees/settings` now includes `family_discount` field
- `calculate_fee()` now uses config-driven team and werkfunctie matching instead of hardcoded `is_recreational_team()` and `is_donateur()`
- `is_recreational_team()` and `is_donateur()` deprecated (kept for migration only)

## [21.0.0] - 2026-02-09

### Added
- Per-season fee category management UI in Settings > Beheer > Contributie
- Season selector toggle for managing current and next season categories
- Drag-and-drop reordering of fee categories with sort order persistence
- Inline editing of category fields: label, amount, age classes, youth flag
- Age class coverage summary showing which Sportlink age classes map to which categories
- API validation feedback: errors (blocking) and warnings (informational) displayed in UI
- Fee category data model with per-season storage in WordPress options
- Config-driven fee calculation replacing hardcoded category constants
- REST API endpoints for category CRUD with structured validation

### Changed
- Fee calculation now reads from per-season category configuration instead of hardcoded values
- Fee settings UI is fully dynamic - no hardcoded fee type names
- Category sort order derived from config, removing duplicated arrays across codebase
- Fee list REST API response includes category metadata for dynamic frontend rendering

### Removed
- Hardcoded fee type definitions (mini, pupil, junior, senior, recreant, donateur) from Settings UI
- Hardcoded category_order arrays from REST API, Google Sheets export, and ContributieList
- Old flat-amount fee settings UI replaced with full category management

## [20.0.0] - 2026-02-08

### Added
- Dynamic filter options on People list derived from database values instead of hardcoded arrays
- REST API endpoint `/rondo/v1/people/filter-options` returning available filters with counts
- Filter dropdowns show count of matching people per option (e.g., "Junior (42)")
- Loading and error states for filter dropdowns with retry functionality
- Generic filter infrastructure for easily adding future dynamic filters

### Changed
- People list "Type lid" filter now shows only values that exist in the database
- People list "Leeftijdsgroep" filter now shows only values that exist in the database
- Team detail page player/staff split now reads from configured role settings instead of hardcoded array

### Fixed
- Volunteer role settings API endpoint now accessible to all authenticated users (was admin-only for GET)

### Removed
- Family tree visualization feature (route `/people/:id/family-tree`, vis-network/vis-data dependencies)
- Hardcoded filter option arrays for Type lid and Leeftijdsgroep in PeopleList

## [19.1.0] - 2026-02-07

### Added
- Configurable role classification for volunteer status in Settings > Beheer > Rollen
- REST API endpoints for volunteer role management (`/rondo/v1/volunteer-roles/available`, `/rondo/v1/volunteer-roles/settings`)
- WordPress options `rondo_player_roles` and `rondo_excluded_roles` replace hardcoded constants
- Admin UI to classify Sportlink job titles as Speler, Uitgesloten, or Vrijwilliger
- Saving role classifications triggers automatic volunteer status recalculation for all people

## [19.0.1] - 2026-02-06

### Fixed
- Documentation references to "important dates" updated to reflect birthdate-on-person model
- Removed stale `/dates` route documentation from frontend architecture
- CardDAV sync docs now correctly reference "Birthday (from person record)"
- API docs now correctly describe birth_year as "derived from birthdate field"
- iCal feed docs now describe birthday subscription feature
- Daily digest docs now reference "Upcoming birthdays" instead of "important dates"

## [19.0.0] - 2026-02-06

### Removed
- Important Dates custom post type and all associated functionality
- Important Dates page in frontend navigation
- Date type taxonomy
- Important Dates widget on PersonDetail page
- ImportantDateModal component
- useDates hook and all date-related API endpoints
- Death date display (is_deceased flag now returns false)
- Backend PHP classes: STADION_Important_Dates, STADION_Date_Types
- 1069 important_date records deleted from production database

### Changed
- Birthdays now stored directly on person records via birthdate ACF field
- iCal feeds generate birthday events from person.birthdate instead of important_date posts
- Daily digest reminders now source birthdays from person records
- FamilyTree and PersonDetail now use person.is_deceased flag from allPeople data
- Import (vCard/Google Contacts) saves birthday to person.birthdate field instead of creating important_date

## [18.1.1] - 2026-02-06

### Fixed
- Prognosis (forecast) mode now uses next season's fee rates instead of current season's rates

## [18.1.0] - 2026-02-05

### Added
- Per-season membership fee settings (current and next season)
- Automatic migration of existing global fees to current season
- Documentation for membership fees system (docs/membership-fees.md)

### Changed
- Settings UI shows two fee sections: current season and next season
- API returns both seasons, accepts season parameter for updates
- Each season saves independently with its own button

## [18.0.0] - 2026-02-05

### Removed
- Slack integration (OAuth, REST endpoints, settings UI, and notifications)
- Slack contact type support in contact editing and vCard import/export
- Monica CRM import (backend importer and settings UI)

## [17.0.0] - 2026-02-05

### Added
- ClubConfig backend service for club-wide settings (club name, accent color, FreeScout URL)
- REST API endpoint `/stadion/v1/config` with admin write + all-users read permissions
- Admin-only club configuration section in Settings with react-colorful color picker
- Live preview for club color changes in Settings
- Dynamic WordPress login page styling from club configuration
- PWA theme-color meta tags read from club config

### Changed
- Renamed "awc" accent color to "club" throughout codebase (Tailwind, CSS, React, PHP)
- FreeScout integration URL now reads from club config (hidden when not configured)
- All AWC-specific comments and references removed from source code
- Documentation uses generic placeholders instead of club-specific domains
- Theme now installable by any sports club without code changes

### Removed
- Legacy awc→club migration code (users migrated in v16.0)
- Hardcoded FreeScout URL in PersonDetail component

## [16.0.0] - 2026-02-05

### Added
- Infix (tussenvoegsel) field for person records — supports Dutch naming convention (e.g., "Jan van de Berg")
- ACF `infix` text field between first_name and last_name (read-only, synced from Sportlink)
- Auto-title generation includes infix: "First Infix Last" with no double spaces when empty
- Infix included in REST API filtered endpoint response and JOIN query
- Global search matches infix field (score: 50)
- vCard export/import: infix maps to N field position 3 (Additional Names)
- Google Contacts export: infix maps to middleName
- Google Contacts API import: reads middleName as infix at all 3 import locations
- Google CSV export: populates "Additional Name" column
- Google CSV import: reads "Additional Name" / "Middle Name" column
- CardDAV: infix in create/update flows
- Frontend PersonEditModal: read-only infix field with "Komt van Sportlink" tooltip
- Frontend PeopleList, VOGList: display infix in name column
- `formatPersonName()` utility for consistent name formatting across frontend

## [14.0.0] - 2026-02-04

### Changed
- Optimized QueryClient defaults to prevent duplicate API calls on page load
- Migrated from BrowserRouter to createBrowserRouter for better route handling
- Modal people selectors now load data only when modal opens (lazy loading)
- Created centralized useCurrentUser hook for query deduplication
- VOG count now cached with 5-minute staleTime
- Backend todo count queries now use SQL COUNT instead of fetching all records

## [8.4.0] - 2026-02-01

### Added
- Google Sheets export for Contributie page (export fee list with all 10 columns, Euro formatting, and totals row)

## [8.3.4] - 2026-01-31

### Added
- Justis status filter on VOG page (filter by whether VOG is submitted to Justis)

## [8.3.3] - 2026-01-31

### Added
- Leeftijdsgroep filter dropdown on /people page
- Custom sorting for leeftijdsgroep (Onder 6 < Onder 10 < Senioren)

## [8.3.2] - 2026-01-30

### Added
- VOG exempt commissies setting - exclude commissies without child contact from VOG requirements

## [8.3.1] - 2026-01-29

### Added
- Visual indicators (small vertical lines) on column resize handles for better discoverability

### Changed
- Removed redundant sort dropdown from People list header (table headers now handle sorting)

### Fixed
- Column resize no longer crashes with "Maximum update depth exceeded" error
- Column resize handles pointer capture release errors gracefully

## [8.3.0] - 2026-01-28

### Added
- Smart Android install prompt after user engagement (2 page views or 1 note)
- iOS install instructions modal with visual Add to Home Screen guide
- Periodic service worker update checking (hourly)
- Engagement tracking for install prompt timing

### Changed
- ReloadPrompt text localized to Dutch
- Install prompts respect dismissal preferences with 7-day cooldown

## [8.2.0] - 2026-01-28

### Added
- Pull-to-refresh gesture on all list views (People, Teams, Commissies, Dates, Todos, Feedback)
- Pull-to-refresh on detail views (Person, Team, Commissie) and Dashboard
- Native-like refresh indicator matching Stadion's accent color

### Fixed
- iOS standalone mode no longer triggers page reload from overscroll bounce

## [7.1.0] - 2026-01-26

### Removed
- **Favorites feature:** Removed the ability to mark people as favorites
  - Removed is_favorite ACF field from person records
  - Removed favorites filter from People list
  - Removed favorites dashboard widget
  - Removed favorites star indicator from person cards and detail views
  - Removed favorites from dashboard customization options
  - Removed is_starred import from Monica importer
- **Workspaces feature:** Completely removed multi-user collaboration functionality
  - Removed workspace CPT and workspace_invite CPT
  - Removed workspace_access taxonomy
  - Removed visibility settings (private/workspace/shared) from all entities
  - Removed workspace navigation, routes, pages, and components
  - Removed workspace member management and invites
  - Removed VisibilitySelector from edit modals
  - Removed workspace-related ACF field groups
  - Simplified access control to author-only model
  - Removed bulk visibility/workspace updates from REST APIs

## [7.0.0] - 2026-01-25

### Changed
- **BREAKING:** Forked from Caelis, renamed project to Stadion
- **BREAKING:** Renamed all `PRM_` prefixes to `STADION_`
- **BREAKING:** Renamed REST API namespace from `prm/v1` to `stadion/v1`
- **BREAKING:** Renamed Organizations to Teams (post type `company` → `team`)
- **BREAKING:** Renamed taxonomy from `company_label` to `team_label`
- **BREAKING:** REST endpoints changed from `/companies` to `/teams`
- Renamed frontend config from `prmConfig` to `stadionConfig`
- Updated user role from `caelis_user` to `stadion_user`
- Teams are now designed to be synced from Sportlink (read-only)
- Work History renamed to Team History in person profiles

### Removed
- Investors field from teams (not needed for sports teams)

## [6.0.0] - 2026-01-20

### Added
- Custom Fields system for admin-defined fields on People and Teams
- Settings UI for creating, editing, and deleting custom fields
- Support for 14 field types: Text, Textarea, Number, Email, URL, Date, Select, Checkbox, True/False, Image, File, Link, Color, Relationship
- Drag-and-drop field reordering with optimistic updates
- Required and unique field validation options
- Custom field display in detail views with type-appropriate rendering
- Custom field columns in list views (configurable per field)
- Custom field search integration in People and Teams
- ACF-native storage using field groups and subfield patterns

## [5.0.0] - 2026-01-18

### Added
- Google Contacts bidirectional sync with Stadion as source of truth
- OAuth connection for Google Contacts in Settings > Connections
- Automatic import from Google Contacts with duplicate detection
- Export Stadion contacts to Google Contacts
- Delta sync using Google syncToken for efficient updates
- Configurable sync frequency (15min, hourly, 6hr, daily)
- Conflict detection with Stadion-wins resolution strategy
- Sync history log in Settings showing recent sync operations
- "View in Google Contacts" link on synced person profiles
- WP-CLI commands for Google Contacts management:
  - `wp stadion google-contacts sync --user-id=ID` - trigger sync
  - `wp stadion google-contacts sync --user-id=ID --full` - full resync
  - `wp stadion google-contacts status --user-id=ID` - check status
  - `wp stadion google-contacts conflicts --user-id=ID` - list conflicts
  - `wp stadion google-contacts unlink-all --user-id=ID` - reset sync

## [4.10.0] - 2026-01-17

### Added
- Manual sync trigger button in Google Contacts settings
- Sync frequency dropdown (15min, hourly, 6 hours, daily)
- Background sync status display showing last sync time
- REST endpoints for sync trigger (/google-contacts/sync) and frequency update (/google-contacts/sync-frequency)
- sync_frequency field in GoogleContactsConnection class
- sync_user_manual() method in GoogleContactsSync for on-demand sync

## [4.9.0] - 2026-01-17

### Added
- Fixed height dashboard widgets (280px) with internal scrolling
- 6 skeleton widgets shown during dashboard loading for layout stability
- Multi-calendar selection for Google Calendar connections via checkbox UI
- Sync events from multiple selected calendars in a single connection
- Connection card shows "N calendars selected" for multi-calendar connections
- Backend `get_calendar_ids()` helper normalizes old single-calendar to new array format
- Two-column EditConnectionModal layout (calendar list left, sync settings right)

### Changed
- Calendar selector changed from dropdown to checkbox list
- Save button disabled when no calendars selected for Google connections
- EditConnectionModal width increased (max-w-2xl) to accommodate two columns

### Fixed
- Events widget no longer jumps during date navigation (placeholderData pattern)

## [4.8.0] - 2026-01-17

### Added
- Meeting detail modal with full meeting information (title, time, location, description)
- Meeting attendee list with avatars showing known vs unknown attendees
- Meeting notes section with auto-save for meeting prep
- Add person from meeting attendee with name extraction from email
- Date navigation on meetings widget with prev/next/today buttons
- Add email to existing person flow with choice popup to avoid duplicates

### Fixed
- HTML entity encoding (&amp;) in calendar event titles

## [4.7.0] - 2026-01-17

### Added
- Dinner activity type for tracking dinner meetings
- Zoom activity type for tracking video calls

### Changed
- Phone call activity type renamed to Phone for brevity

### Fixed
- Topbar z-index now stays above selection toolbar on People screen
- Person header spacing between "at" and team name

## [4.5.0] - 2026-01-16

### Added
- Per-connection sync_to_days setting (1 week to 90 days forward)
- Per-connection sync_frequency setting (15 min, 30 min, hourly, 4 hours, daily)
- Background sync respects per-connection frequency settings with `is_sync_due()` check
- Calendar list API endpoint `GET /stadion/v1/calendar/connections/{id}/calendars`
- Calendar selector dropdown in EditConnectionModal
- Connection card displays selected calendar name as subtitle
- `list_calendars()` method in GoogleProvider for fetching available calendars
- `next_sync` timestamp in sync status endpoint

### Fixed
- Duplicate calendar events from race conditions via transient-based sync lock
- Contact matching in CLI/cron contexts by setting user context before queries
- Google vendor class namespace resolution (added absolute namespace prefixes)

## [4.4.0] - 2026-01-16

### Added
- Comprehensive codebase audit (AUDIT.md) with namespace hierarchy design
- PSR-4 namespaces for 38 PHP classes across 9 namespace groups
- Composer autoloading with classmap for includes/ directory
- 38 backward-compatible class aliases (STADION_* → Stadion\*)
- PHPCS Generic.Files.OneClassPerFile rule enabled
- Daily debug.log rotation via WP-Cron with 7-day retention

### Changed
- Split notification channel classes into separate files (one-class-per-file compliance)
- Removed manual stadion_autoloader() function (52 lines)
- All classes now use proper PHP namespaces (Stadion\Core, Stadion\REST, etc.)

## [4.3.0] - 2026-01-16

### Added
- WordPress Coding Standards (WPCS 3.3) installed via Composer
- PHPCS configuration file (phpcs.xml.dist) with WordPress-Extra standard
- Composer lint scripts (`composer lint`, `composer lint:fix`)
- Complete wp-config.php configuration documentation in README.md

### Changed
- Converted entire codebase to short array syntax ([] instead of array())
- Disabled Yoda conditions for improved code readability
- PHPCS violations reduced from 49,450 to 46 (99.9% reduction)
- Text domain standardized to 'stadion' throughout codebase
- All date() calls converted to gmdate() for timezone safety

## [4.2.0] - 2026-01-15

### Added
- DomErrorBoundary component for graceful recovery from browser extension DOM conflicts
- DOM modification prevention via `translate="no"` attribute and Google notranslate meta tag
- Connections tab in Settings with subtabs for Calendars, CardDAV, and Slack
- Automatic calendar event re-matching when person email addresses change
- WP-CLI command `wp prm calendar rematch --user-id=ID` for manual re-matching

### Changed
- Settings page reorganized: external service connections consolidated under Connections tab
- Notifications tab simplified to show only channel toggles and preferences
- OAuth redirect URLs updated to use new Connections tab structure

## [4.1.0] - 2026-01-15

### Added
- Dynamic favicon that updates when accent color changes
- Dashboard restructured to 3-row layout (Stats | Activity | Favorites)
- Timezone-aware meeting times using ISO 8601 format

### Fixed
- Dark mode contrast for CardDAV connection details and search modal
- Deploy procedure now uses two-step rsync to prevent MIME type errors from stale artifacts

## [4.0.0] - 2026-01-15

### Added
- Google Calendar OAuth2 integration with automatic token refresh
- CalDAV provider supporting iCloud, Fastmail, Nextcloud, and generic servers
- Calendar event custom post type for caching synced events
- Email-first contact matching algorithm with confidence scores
- Calendar settings UI with connection management
- Person profile Meetings tab with upcoming/past meetings
- Log as Activity functionality for past meetings
- Background sync via WP-Cron every 15 minutes
- Today's Meetings dashboard widget
- WP-CLI commands: `wp prm calendar sync/status/auto-log`

## [3.8.0] - 2026-01-15

### Added
- Color scheme toggle (Light/Dark/System) in Settings Appearance
- Accent color picker with 4 color options (blue, violet, rose, amber)
- useTheme hook with localStorage caching
- Dark mode support across all components

### Fixed
- Dark mode contrast issues in menus, icons, and overdue items

## [3.7.0] - 2026-01-15

### Added
- TodoModal opens from Dashboard when clicking todo cards (no navigation away)
- View-first mode for existing todos showing formatted date, rendered notes, and person chips
- Edit button in view mode to switch to edit mode

### Changed
- Default due date for new todos changed from today to tomorrow
- Cancel button in edit mode returns to view mode (for existing todos) instead of closing modal

## [3.6.0] - 2026-01-14

### Changed
- Reduced initial bundle from 460 KB to 50 KB via modal lazy loading
- GlobalTodoModal, PersonEditModal, TeamEditModal, and ImportantDateModal now load on demand
- TipTap editor (~370 KB) only loads when opening modals that need it
- Initial load improved from ~767 KB to ~400 KB total

## [3.4.0] - 2026-01-14

### Added
- Labels CRUD interface at `/settings/labels` with tabbed UI for person and team labels
- 8 new API methods for label management (getPersonLabels, createPersonLabel, etc.)
- Awaiting todos count in dashboard stats (5-column grid layout)
- Build-time based refresh detection using manifest.json mtime

### Changed
- Teams list website URLs are now clickable blue links opening in new tab
- Slack contact details simplified to show only label as clickable link
- Timeline panel on person profile now uses full 2-column width on desktop
- Dashboard stats grid expanded from 4 to 5 columns on desktop

### Removed
- Labels column from Teams list (column, sorting, bulk action removed)

## [3.3.0] - 2026-01-14

### Added
- WYSIWYG notes field for todo descriptions (ACF field)
- Multi-person todo linking with related_persons multi-value field
- TodoModal collapsible notes editor with RichTextEditor
- Multi-person chip selector in TodoModal (edit mode only)
- GlobalTodoModal multi-person selection and notes support
- Stacked avatar display in TodosList (max 3 + overflow)
- Stacked avatar display in PersonDetail todos sidebar (max 2 + overflow)
- Cross-person todo visibility with "Also:" indicator
- `wp prm todos migrate-persons` WP-CLI command for data migration
- Thumbnail field in timeline API persons array for avatar display

### Changed
- TodoModal now shows multi-person selector when editing (new todos context-bound to person page)
- PersonDetail sidebar uses smaller avatars (w-5 h-5) for compact display
- Current person filtered from "Also:" display (only shows OTHER linked people)

## [3.2.0] - 2026-01-14

See previous changelog entry for v1.79.0 (Person Profile Polish milestone).

## [1.79.0] - 2026-01-14

### Added
- Current position (job title + team) display in PersonDetail header
- Persistent todos sidebar visible across all PersonDetail tabs
- Mobile todos floating action button (FAB) for screens below lg breakpoint
- Mobile todos slide-up panel with full CRUD functionality
- CSS keyframe animation for mobile panel slide-up effect

### Changed
- PersonDetail layout changed from flex to 3-column CSS grid for equal-width columns
- Timeline endpoint now queries all todo post statuses (stadion_open, stadion_awaiting, stadion_completed)
- Timeline endpoint returns proper `status` field instead of deprecated `is_completed`

### Fixed
- Timeline endpoint wasn't returning todos (was querying 'publish' status instead of custom statuses)

## [1.78.0] - 2026-01-14

### Added
- `TodoCptTest.php` PHPUnit test class with 16 tests covering:
  - CPT registration (post type exists, REST support)
  - Access control (user isolation, admin visibility)
  - REST API CRUD operations (GET, POST, PUT, DELETE)
  - Dashboard integration (open_todos_count)
  - Completion filter functionality

### Changed
- `SearchDashboardTest.php` updated to use CPT-based todos instead of comment-based
  - `createTodo()` helper now creates `stadion_todo` posts
  - Added `STADION_REST_Todos` route registration

## [1.77.0] - 2026-01-14

### Added
- WP-CLI command `wp prm todos migrate` to migrate comment-based todos to CPT
  - Supports `--dry-run` flag to preview changes without modifying data
  - Preserves all metadata: related_person, is_completed, due_date
  - Sets visibility to private (default for migrated todos)
  - Deletes original comments after successful migration

### Changed
- Dashboard `count_open_todos()` now queries `stadion_todo` CPT instead of comments
  - Uses `WP_Query` with access control filtering via `STADION_Access_Control` hooks

### Removed
- Legacy comment-based todo code from `STADION_Comment_Types`:
  - `TYPE_TODO` constant
  - Todo REST routes (`/people/{id}/todos`, `/todos/{id}`)
  - Todo methods: `get_todos()`, `create_todo()`, `update_todo()`, `delete_todo()`
  - Todo meta registration (`is_completed`, `due_date`)
- Legacy `get_all_todos()` method from `STADION_REST_API` (now handled by `STADION_REST_Todos`)
- Legacy `/stadion/v1/todos` route from `STADION_REST_API` (now handled by `STADION_REST_Todos`)

## [1.76.0] - 2026-01-14

### Added
- `STADION_REST_Todos` class for full CRUD operations on the todo CPT via REST API
  - Person-scoped endpoints: GET/POST `/stadion/v1/people/{person_id}/todos`
  - Global endpoints: GET `/stadion/v1/todos` with optional `completed` filter parameter
  - Single todo endpoints: GET/PUT/DELETE `/stadion/v1/todos/{id}`
  - Response format matches existing comment-based todo system for seamless frontend migration
  - Proper permission callbacks using `check_person_access()` and `check_user_approved()`
  - Access control integration via existing `STADION_Access_Control` filters

## [1.75.0] - 2026-01-14

### Added
- `stadion_todo` custom post type for tracking todos/tasks related to people
  - Post type slug: `stadion_todo`, REST base: `todos`
  - Internal only (public: false) but visible in admin and REST API
  - Supports title (todo text), editor (optional notes), and author
  - Menu position after Important Dates with dashicons-yes-alt icon
- ACF field group for todo metadata (`group_todo_fields.json`)
  - `related_person`: post_object field linking to a person (required)
  - `is_completed`: true_false toggle for completion status
  - `due_date`: date_picker for optional due date (Y-m-d format)
  - `_visibility`: select field for private/workspace visibility
  - `_assigned_workspaces`: taxonomy field for workspace assignment (conditional on visibility)
- Access control integration for `stadion_todo` post type
  - Added to `$controlled_post_types` array for automatic query filtering
  - REST API query filtering via `rest_stadion_todo_query` hook
  - REST API single item access via `rest_prepare_stadion_todo` hook
  - Workspace ID conversion via `rest_after_insert_stadion_todo` hook

## [1.74.0] - 2026-01-13

### Changed
- Lazy load heavy third-party libraries for further bundle optimization
  - vis-network (~526 KB) loads only when viewing family tree pages
  - TipTap editor (~371 KB) loads only when opening note/activity modals
  - FamilyTree page chunk reduced from 534 KB to 9 KB
  - QuickActivityModal chunk reduced from 383 KB to 13 KB
  - Initial load now 435 KB raw (no change in core bundles)
  - Extracted richTextUtils.js for proper code splitting

## [1.73.0] - 2026-01-13

### Changed
- Implemented route-based lazy loading with React.lazy and Suspense
  - All 16 page components now load on demand when routes are visited
  - Initial bundle reduced from 1,336 KB to 87 KB (main chunk only)
  - Total initial load (vendor + utils + main + CSS): ~435 KB raw / ~128 KB gzipped
  - Heavy libraries (vis-network, TipTap editor) only load when needed
  - Added PageLoader spinner for smooth loading states

## [1.72.0] - 2026-01-13

### Changed
- Implemented vendor chunking for improved bundle caching
  - Split vendor chunk (React, React DOM, React Router, TanStack Query): 210 KB
  - Split utils chunk (date-fns, clsx, zustand, axios, react-hook-form): 96 KB
  - Main application chunk remains at 1,336 KB (pending lazy loading in future plans)
  - Stable dependencies now cached separately, reducing cache invalidation on app updates

## [1.71.1] - 2026-01-13

### Fixed
- Team edit now properly saves visibility and workspace changes
  - Form was passing visibility values but handleSaveTeam was ignoring them
  - Now uses form values instead of just preserving existing values

## [1.71.0] - 2026-01-13

### Added
- WP-CLI command `wp prm dates regenerate-titles` to update existing Important Date titles
  - Supports `--dry-run` flag to preview changes
  - Skips dates with custom labels
  - Regenerates titles using full names for consistency

### Changed
- Important Date titles now use full names instead of first names only
  - Frontend auto-generation updated to use "Jan Ippen's Birthday" format
  - Backend already used full names (no changes needed)
  - Improves clarity when multiple people share the same first name

## [1.70.1] - 2026-01-13

### Fixed
- Important Date modal now defaults to today's date when creating new dates
- Editing important dates no longer fails with 400 error about required _visibility field
- Cache invalidation after editing important dates now uses correct query key

## [1.70.0] - 2026-01-13

### Added
- Bulk actions for Teams list view
  - Bulk visibility change (private/workspace)
  - Bulk workspace assignment
  - Bulk label management (add/remove mode toggle)
- Actions dropdown in Teams selection toolbar
- Bulk update REST endpoint for teams (`POST /stadion/v1/teams/bulk-update`)
- `useBulkUpdateTeams` hook for React components

### Changed
- Teams now have full bulk action parity with People list view

## [1.69.0] - 2026-01-13

### Added
- Teams list view with tabular layout (replacing card grid)
  - Columns: checkbox, logo, name, industry, website, workspace, labels
  - SortableHeader component for clickable column sorting
  - Selection checkboxes with select all/none functionality
  - Sticky table header and selection toolbar
  - Alternating row colors for better readability
- Header sort controls for Teams
  - Sort field dropdown (Name, Industry, Website, Workspace, Labels)
  - Sort direction toggle button

### Changed
- Teams page now uses list view instead of card grid
- Teams data includes team labels for display

### Removed
- TeamCard component (replaced by TeamListRow)
- Grid-based card layout for teams

## [1.68.0] - 2026-01-13

### Changed
- People list view now has dedicated image column (before First Name)
  - Images/initials shown in narrow column without header label
  - First Name header now aligns directly with first name values

### Removed
- Card view toggle from People list (list view is now the only view)
- PersonCard component (no longer needed)
- View mode localStorage persistence (no longer needed)

## [1.67.0] - 2026-01-13

### Added
- Bulk team assignment modal in list view Actions dropdown
  - Search/filter teams by name
  - Select team to assign to all selected people
  - "Clear team" option to remove current team
- Bulk labels management modal in list view Actions dropdown
  - Add/Remove mode toggle for label operations
  - Multi-select labels for batch operations
  - Add labels appends without replacing existing labels
  - Remove labels removes selected labels from people

## [1.66.1] - 2026-01-13

### Added
- Extended bulk-update endpoint with team and label support
  - `team_id`: Set current team for selected people (or clear with null)
  - `labels_add`: Add person labels to selected people in bulk
  - `labels_remove`: Remove person labels from selected people in bulk

## [1.66.0] - 2026-01-13

### Added
- Clickable column headers in list view with sort direction indicators
  - Click any column header to sort by that field
  - Shows arrow indicator (up/down) for active sort column
  - Click same header again to toggle sort direction
- Sticky table header that remains visible when scrolling
- Sticky selection toolbar when contacts are selected
  - Selection toolbar stays above the table header for easy access

## [1.65.0] - 2026-01-13

### Added
- Split Name column into separate First Name and Last Name columns in list view
- Labels column in list view displaying person labels as styled pills
- Zebra striping on list view rows for improved readability
- Extended sorting options: Team, Workspace, and Labels
  - Team sorting uses team name (empty sorts last)
  - Workspace sorting uses workspace names (empty sorts last)
  - Labels sorting uses first label name (empty sorts last)

## [1.64.1] - 2026-01-13

### Fixed
- Workspace column in list view now updates immediately after bulk workspace assignment (no refresh required)

## [1.64.0] - 2026-01-13

### Added
- Bulk actions UI for managing multiple contacts at once
  - Actions dropdown in selection toolbar with "Change visibility" and "Assign to workspace" options
  - Bulk visibility modal to change privacy settings for selected contacts
  - Bulk workspace modal to assign selected contacts to workspaces
  - Loading states and success/error handling for bulk operations

## [1.63.0] - 2026-01-13

### Added
- Bulk update REST endpoint `/stadion/v1/people/bulk-update` for batch operations
  - Accepts array of person IDs and updates object with visibility and/or workspace assignments
  - Validates ownership of each post before updating
  - Returns success/failure details for each person
- `useBulkUpdatePeople` React hook for bulk operations from the frontend
- `bulkUpdatePeople` API client method for REST endpoint access

## [1.62.4] - 2026-01-13

### Fixed
- Workspace assignments now correctly save when editing a person (using REST API action instead of ACF filter)

## [1.62.3] - 2026-01-13

### Fixed
- Workspace assignments now correctly save when editing a person (added ACF filter to convert workspace post IDs to taxonomy term IDs)

## [1.62.2] - 2026-01-13

### Fixed
- Person edit modal now correctly saves visibility and workspace assignments

## [1.62.1] - 2026-01-13

### Fixed
- List view workspace column now correctly displays workspace names (fixed type coercion for workspace IDs)
- View mode preference (card/list) now persists across page reloads via localStorage

## [1.62.0] - 2026-01-13

### Added
- List view for People screen with tabular layout
  - Toggle between card view and list view using LayoutGrid/List icons
  - Table displays Name (with avatar, deceased marker, favorite star), Team, and Workspace columns
  - Rows link to person detail page
- Multi-select infrastructure for bulk operations
  - Checkbox selection for individual rows and select all/none
  - Header checkbox shows checked/partial/unchecked state based on selection
  - Selection toolbar shows count and clear button
  - Selection automatically clears when filters change

## [1.61.1] - 2026-01-13

### Added
- Multi-user system documentation (`docs/multi-user.md`)
  - Comprehensive guide covering workspaces, visibility, sharing, and collaborative features
  - Migration instructions for upgrading single-user installations
  - REST API endpoint reference for workspace operations

### Changed
- Updated access control documentation (`docs/access-control.md`)
  - Documented permission resolution chain (author > private > workspace > shared > deny)
  - Added permission levels section explaining return values from `get_user_permission()`
  - Documented visibility settings and workspace access checking
  - Added direct sharing documentation with `_shared_with` meta structure

## [1.61.0] - 2026-01-13

### Added
- Multi-user migration WP-CLI command for upgrading existing installations
  - `wp prm multiuser migrate` sets visibility to "private" on all existing contacts, teams, and important dates
  - `wp prm multiuser migrate --dry-run` previews changes without making them
  - `wp prm multiuser validate` checks migration status and reports any posts missing visibility
  - User-friendly output with progress, summary, and next steps guidance

## [1.60.0] - 2026-01-13

### Added
- Workspace activity digest integration for collaborative awareness
  - Daily digest now includes @mention notifications queued via digest preference
  - Workspace activity section shows shared notes from other workspace members (last 24 hours)
  - Email subject line updates to indicate when team activity is included
  - Mentions shown with blue accent styling, workspace activity with green accent styling
- Slack digest support for collaborative content
  - Mentions and workspace activity sections added to Slack notification blocks
  - Consistent formatting with email digest presentation

### Changed
- STADION_Reminders now gathers mentions and workspace activity before sending digests
- Empty digests are now skipped when user has no dates, todos, mentions, or workspace activity

## [1.59.1] - 2026-01-13

### Fixed
- Team editing now includes visibility fields in REST API payload to satisfy ACF required field validation

## [1.59.0] - 2026-01-13

### Added
- @mention notification system for collaborative features
  - STADION_Mention_Notifications class handles notification delivery when users are mentioned
  - Immediate email notifications or queue for daily digest based on user preference
  - User preference stored in `stadion_mention_notifications` user meta (digest/immediate/never)
  - Self-mentions are automatically ignored (no notification sent)
- MentionInput integration in NoteModal for workspace contacts
  - NoteModal now uses MentionInput component for contacts shared with workspaces
  - Regular RichTextEditor used for private contacts (backward compatible)
  - Workspace IDs passed through to enable member autocomplete
- Mention notification preference in Settings
  - New "Mention notifications" dropdown in Notifications tab
  - Three options: Include in daily digest (default), Send immediately, Don't notify me
  - REST API endpoint `/stadion/v1/user/mention-notifications` for preference management

## [1.58.0] - 2026-01-13

### Added
- Note visibility controls for collaborative note-taking
  - Notes can be marked as private (only author sees) or shared (visible to all who can see the contact)
  - Default visibility is private, preserving single-user experience
  - `_note_visibility` comment meta field stores visibility setting
  - API endpoints support visibility parameter for create/update operations
  - Timeline and notes endpoints filter based on visibility
  - NoteModal includes visibility toggle when contact is shared with workspace or other users
  - TimelineView displays Lock/Globe icons indicating note visibility
  - Shared notes have subtle blue left border for visual distinction
- New @mentions infrastructure for collaborative notes
  - MentionInput React component using react-mentions library
  - Workspace member search API endpoint (`/stadion/v1/workspaces/members/search`)
  - STADION_Mentions PHP class for parsing, storing, and rendering @mentions
  - Mentioned user IDs stored in comment meta `_mentioned_users`
  - Action hook `stadion_user_mentioned` fires when users are mentioned
- Workspace iCal calendar feed support
  - New `/workspace/{id}/calendar/{token}.ics` endpoint for workspace calendars
  - Includes important dates for all contacts shared with the workspace
  - Token-based authentication validates user membership
  - Calendar Subscription UI in WorkspaceDetail page with copy button
  - iCal URL API endpoint now returns raw token for constructing workspace URLs

## [1.57.2] - 2026-01-13

### Added
- New `wp prm carddav reset_sync` CLI command to force full CardDAV resync

### Fixed
- CardDAV sync token key consistency (int vs string) causing sync to fail

## [1.57.1] - 2026-01-13

### Fixed
- CardDAV sync now tracks changes made via web UI (previously only tracked CardDAV-originated changes)
- New contacts created in Stadion web interface now properly sync to CardDAV clients (iPhone, etc.)

## [1.57.0] - 2026-01-13

### Changed
- Refactored team creation into shared `useCreateTeam` hook in `useTeams.js` (DRY principle)
- Updated TeamsList.jsx and Layout.jsx to use shared hook

### Fixed
- Add missing `_visibility` and `_assigned_workspaces` fields to team quick-add in Layout.jsx

## [1.56.0] - 2026-01-13

### Changed
- Refactored date creation into shared `useCreateDate` hook in `useDates.js` (DRY principle)
- Updated DatesList.jsx and Layout.jsx to use shared hook

## [1.55.1] - 2026-01-13

### Fixed
- Add missing `_visibility` field to all date creation payloads (DatesList, PersonDetail, Layout quick-add, birthday creation)

## [1.55.0] - 2026-01-13

### Added
- New WP-CLI command `wp prm visibility set_defaults` to set default visibility for existing posts

### Changed
- Refactored `useCreatePerson` hook to contain full person creation logic (payload building, Gravatar sideload, birthday creation)
- Updated PeopleList.jsx and Layout.jsx to use shared `useCreatePerson` hook (DRY principle)

## [1.54.1] - 2026-01-13

### Fixed
- Add missing `_visibility` and `_assigned_workspaces` fields to quick-add person mutation in Layout.jsx

## [1.54.0] - 2026-01-13

### Added
- `WorkspaceSettings` page for workspace owners to edit name/description and delete workspace
- `WorkspaceInviteAccept` page for users to accept workspace invitations via email links
- Routes for `/workspaces/:id/settings` and `/workspace-invite/:token`
- Delete confirmation requires typing workspace name to prevent accidental deletion

## [1.53.0] - 2026-01-13

### Added
- ShareModal component for sharing contacts/teams with specific users
- `useSharing.js` hook with `useShares`, `useAddShare`, `useRemoveShare`, `useUserSearch` hooks
- Share REST endpoints for People (`/stadion/v1/people/{id}/shares`)
- Share REST endpoints for Teams (`/stadion/v1/teams/{id}/shares`)
- User search endpoint (`/stadion/v1/users/search`) for finding users to share with
- Share button in PersonDetail page header
- Share button in TeamDetail page header

## [1.52.0] - 2026-01-13

### Added
- `WorkspacesList` page for viewing and managing workspaces
- `WorkspaceDetail` page with member list and role management
- `WorkspaceCreateModal` for creating new workspaces
- `WorkspaceInviteModal` for sending workspace invitations
- Role badges (Owner, Admin, Member, Viewer) with appropriate styling
- Workspace navigation item in sidebar
- Routes for /workspaces and /workspaces/:id

## [1.51.0] - 2026-01-13

### Added
- `VisibilitySelector` component for setting visibility (private/workspace) on contacts and teams
- Visibility controls integrated into PersonEditModal (add and edit modes)
- Visibility controls integrated into TeamEditModal (add and edit modes)
- Visibility and workspace assignment fields included in person/team create payloads

## [1.50.0] - 2026-01-13

### Added
- Ownership filter (All/My Contacts/Shared with Me) to People list
- Ownership filter (All/My Teams/Shared with Me) to Teams list
- Workspace filter dropdown to People and Teams lists
- Filter chips for active ownership and workspace filters
- "No results match your filters" empty state with clear filters button

## [1.49.0] - 2026-01-13

### Added
- TanStack Query hooks for workspace operations (`useWorkspaces.js`)
- Workspace API methods in `client.js` (workspaces, members, invites)
- Sharing API methods in `client.js` (shares, user search)
- `useWorkspaces`, `useWorkspace`, `useCreateWorkspace`, `useUpdateWorkspace`, `useDeleteWorkspace` hooks
- `useAddWorkspaceMember`, `useRemoveWorkspaceMember`, `useUpdateWorkspaceMember` hooks
- `useWorkspaceInvites`, `useCreateWorkspaceInvite`, `useRevokeWorkspaceInvite` hooks
- `useValidateInvite`, `useAcceptInvite` hooks for public invite flow

## [1.48.0] - 2026-01-13

### Added
- Workspace invitation REST API endpoints in `STADION_REST_Workspaces`
- POST /stadion/v1/workspaces/{id}/invites - Create and send invitation email
- GET /stadion/v1/workspaces/{id}/invites - List pending invites
- DELETE /stadion/v1/workspaces/{id}/invites/{invite_id} - Revoke pending invite
- GET /stadion/v1/invites/{token} - Validate invite (public, no auth required)
- POST /stadion/v1/invites/{token}/accept - Accept invite and join workspace
- HTML email template for invitation notifications

## [1.47.0] - 2026-01-13

### Added
- `workspace_invite` Custom Post Type for tracking workspace invitations
- ACF field group for invite metadata (email, role, token, status, expiry)
- Invites appear in admin under Workspaces menu for easy management

## [1.46.0] - 2026-01-13

### Added
- Workspace term sync functionality in `STADION_Taxonomies`
- Auto-creates `workspace-{ID}` terms when workspaces are published
- Updates term names when workspace titles change
- Removes terms when workspaces are permanently deleted
- ACF field for assigning contacts to workspaces (shown when visibility = workspace)
- New `STADION_REST_Workspaces` class for workspace REST API endpoints
- GET/POST /stadion/v1/workspaces for listing and creating workspaces
- GET/PUT/DELETE /stadion/v1/workspaces/{id} for workspace details and management
- POST /stadion/v1/workspaces/{id}/members for adding members
- DELETE/PUT /stadion/v1/workspaces/{id}/members/{user_id} for removing and updating members
- Permission callbacks for workspace access, admin, and owner checks

## [1.45.0] - 2026-01-13

### Added
- Extended access control for visibility, workspace membership, and direct shares
- `get_accessible_post_ids()` now includes workspace-visible and shared posts
- New `get_user_permission()` method returns permission level (owner, admin, member, viewer, edit, view)
- Full permission resolution chain: author → private → workspace → shares → deny

### Changed
- `user_can_access_post()` now checks full visibility/workspace/share chain

## [1.44.0] - 2026-01-13

### Added
- Workspace membership management system via `STADION_Workspace_Members` class
- User meta storage for workspace memberships with roles (admin, member, viewer)
- Methods for adding, removing, and updating user workspace memberships
- Query helpers to get user workspaces, workspace members, and role checks
- Automatic workspace owner membership: workspace creators are auto-added as admin members
- Protection against removing workspace owner from membership
- ACF visibility field group for Person, Team, and Important Date post types
- Visibility options: private (default), workspace, and shared with specific users
- `STADION_Visibility` helper class for managing visibility and sharing
- Share management methods: add_share, remove_share, get_shares, user_has_share
- `_shared_with` post meta for storing direct user shares with permissions

## [1.43.1] - 2026-01-13

### Added
- workspace_access taxonomy for assigning contacts to workspaces
- REST API endpoint `/wp/v2/workspace_access` for workspace access terms

## [1.43.0] - 2026-01-13

### Added
- Workspace Custom Post Type for multi-user collaboration support
- REST API endpoint `/wp/v2/workspaces` for workspace management

## [1.42.7] - 2026-01-13

### Changed
- Removed all console.error() calls from React components for cleaner production code
- Error handling now shows user-friendly alerts instead of logging to console

## [1.42.6] - 2026-01-13

### Fixed
- Fixed double-encoding of HTML entities in REST API responses (& showing as &amp;)
- sanitize_text() now correctly decodes entities for JSON output (React handles XSS escaping)

## [1.42.5] - 2026-01-13

### Changed
- Added XSS sanitization to REST API responses using WordPress native functions
- Added sanitize_text(), sanitize_rich_content(), sanitize_url() helpers to STADION_REST_Base
- All user-supplied content in API responses now properly escaped (defense-in-depth)

## [1.42.4] - 2026-01-13

### Changed
- Webhook URL validation now restricts to hooks.slack.com domain only (prevents SSRF attacks)
- Added domain validation in both validate_callback and update_slack_webhook method

## [1.42.3] - 2026-01-13

### Changed
- Slack bot tokens are now encrypted using sodium_crypto_secretbox instead of base64 encoding
- Added encrypt_token/decrypt_token helper methods to STADION_REST_Slack class
- Legacy base64-encoded tokens are automatically migrated on first read
- Graceful fallback to base64 if STADION_ENCRYPTION_KEY constant is not defined

## [1.42.2] - 2026-01-09

### Fixed
- ImportantDateModal now correctly displays selected people when editing a date
- ImportantDateModal now handles date_type names from API (converts to IDs for form)
- ImportantDateModal no longer sends `[null]` for date_type when saving

## [1.42.1] - 2026-01-09

### Fixed
- STADION_THEME_VERSION now reads from style.css instead of being hardcoded to 1.0.0

## [1.42.0] - 2026-01-09

### Added
- Version check system for PWA/mobile app cache invalidation
- New `/stadion/v1/version` REST API endpoint returns current theme version
- `useVersionCheck` hook monitors for new versions every 5 minutes and on tab visibility change
- Update banner appears at top of screen when a new version is available, with one-click reload

## [1.41.3] - 2026-01-09

### Fixed
- Gender symbol now aligns properly with pronouns and age on mobile

## [1.41.2] - 2026-01-09

### Fixed
- Pronouns are now properly saved when editing or creating a person

## [1.41.1] - 2026-01-09

### Changed
- PersonDetail: Pronouns now displayed between gender symbol and age (e.g., "♂ — they/them — 35 years old")

## [1.41.0] - 2026-01-09

### Added
- Pronouns field added to person records
- vCard export: Pronouns exported as both PRONOUNS (RFC 9554) and X-PRONOUNS (Apple)
- vCard import: Pronouns parsed from PRONOUNS and X-PRONOUNS properties
- CardDAV: Full pronouns sync support
- PersonEditModal: Pronouns field added alongside gender

## [1.40.1] - 2026-01-09

### Added
- vCard import: Base64 encoded photos are now imported and sideloaded as featured images
- CardDAV: Photo sync support for both base64 encoded and URL-based photos

## [1.40.0] - 2026-01-09

### Added
- vCard export: Social links now use X-SOCIALPROFILE for better client compatibility
- vCard export: GENDER field is now exported (M/F/O/N codes)
- vCard export: Slack contacts exported as IMPP;X-SERVICE-TYPE=Slack
- vCard import: X-SOCIALPROFILE parsing for social network profiles
- vCard import: GENDER field parsing and mapping to system gender values
- vCard import: IMPP parsing for Slack contacts

### Changed
- vCard export: LinkedIn, Twitter, Instagram, Facebook use X-SOCIALPROFILE instead of generic URL

## [1.39.6] - 2026-01-09

### Added
- vCard import: NOTE lines are now imported as timeline notes

### Changed
- vCard import: Multiple NOTE entries are now supported (all imported as separate timeline notes)
- vCard import: Phone labels (Home/Work) now preserved during import
- STADION_VCard_Import now uses notes array internally for consistency

## [1.39.5] - 2026-01-09

### Changed
- vCard import: Email with TYPE=HOME/WORK now sets label to "Home"/"Work"
- vCard import: Phone with TYPE=CELL (even with VOICE/pref) now correctly imports as mobile
- vCard import: Phone with TYPE=HOME/WORK now sets label accordingly
- vCard export: Photos now embedded inline as base64 per RFC 2426 instead of URI reference

## [1.39.4] - 2026-01-09

### Added
- WP-CLI command `wp prm vcard get <person_id>` to export vCard for a person
- WP-CLI command `wp prm vcard parse <file>` to preview what a vCard import would contain

## [1.39.3] - 2026-01-09

### Changed
- Timeline Note and Activity buttons now use distinct icons (StickyNote and MessageCircle) visible on mobile

## [1.39.2] - 2026-01-09

### Changed
- Moved "View family tree" button to Relationships card header
- Simplified Add buttons to just "+" icon with tooltip for: Relationships, Important dates, Addresses, Todos, Work history

## [1.39.1] - 2026-01-09

### Changed
- Tab content within PersonDetail now uses masonry layout (CSS columns)
- Responsive: 1 column on mobile, 2 columns on tablet/desktop
- Cards flow vertically first, then into next column for optimal space usage

## [1.39.0] - 2026-01-09

### Changed
- PersonDetail page now uses tab-based interface with three tabs: Profile, Timeline, and Work
- Profile tab contains: Contact information, Addresses, Important dates, How we met, Relationships
- Timeline tab contains: Todos, Timeline (activities/notes)
- Work tab contains: Work history, Investments, Colleagues
- "Events" section renamed to "Important dates"
- Removed three-column grid layout in favor of cleaner tab-based team

## [1.38.1] - 2026-01-09

### Fixed
- Links in activities/notes now visually styled as links (blue, underlined)
- Links in activities/notes now open in new tab with proper security attributes
- List items (ul/ol) in activities/notes now display proper bullets/numbers

## [1.38.0] - 2026-01-09

### Added
- Colleagues card on PersonDetail page - shows current employees from the same team/teams
- Colleagues are only displayed if the person has a current job (no end date)
- Colleagues sorted alphabetically with job title displayed

## [1.37.0] - 2026-01-09

### Changed
- Slack contacts now appear in Contact Details section (with link) instead of social icons
- WhatsApp icon now appears in social icons if a mobile number exists
- Removed WhatsApp button next to mobile numbers (now in social icons row)
- Links in activities and notes are now automatically clickable (using WordPress make_clickable)

## [1.36.0] - 2026-01-09

### Added
- TeamEditModal now supports full editing with all fields (parent team, investors)
- Parent team selector with searchable dropdown in TeamEditModal
- Investors multi-select (people and teams) in TeamEditModal

### Changed
- TeamDetail "Edit" button now opens TeamEditModal instead of navigating to separate page
- Logo upload remains on TeamDetail page (hover over logo to upload)

### Removed
- TeamForm.jsx removed - all team creation/editing now via TeamEditModal
- Routes `/teams/new` and `/teams/:id/edit` removed

## [1.35.0] - 2026-01-09

### Added
- PersonEditModal now supports full editing with all fields (nickname, gender, how we met, favorite)
- vCard import support in PersonEditModal when creating new people (drag & drop or browse)
- Gravatar auto-fetch when email is provided in person creation
- Birthday creation support when creating a new person

### Changed
- PersonDetail "Edit" button now opens PersonEditModal instead of navigating to separate page
- PersonEditModal shows email/phone/birthday fields only when creating (editing contacts separately)

### Removed
- PersonForm.jsx removed - all person creation/editing now via PersonEditModal
- Routes `/people/new` and `/people/:id/edit` removed

## [1.34.0] - 2026-01-09

### Added
- PersonEditModal: Quick add person from header + button, People list, and empty states
- TeamEditModal: Quick add team from header + button, Teams list, and empty states
- All "Add" buttons throughout the app now open modals instead of navigating to separate pages

### Changed
- Header + button now opens modals for Person, Team, Todo, and Date creation
- People list "Add person" button now opens modal
- Teams list "Add team" button now opens modal
- Dates list "Add date" button now opens modal

## [1.33.0] - 2026-01-09

### Added
- ImportantDateModal: Add/edit important dates directly from person detail page via modal
- RelationshipEditModal: Add/edit relationships directly from person detail page via modal
- AddressEditModal: Add/edit addresses directly from person detail page via modal
- WorkHistoryEditModal: Add/edit work history directly from person detail page via modal

### Changed
- All person-related forms now open as modals instead of navigating to separate pages
- Improved UX with "Add one" links when sections are empty

### Removed
- Standalone page routes for dates, relationships, addresses, and work history forms
- Old form components (DateForm, RelationshipForm, AddressForm, WorkHistoryForm)

## [1.32.0] - 2026-01-09

### Added
- Contact Edit Modal: Edit all contact details (email, phone, social links) in a single modal dialog
- Ability to add, edit, and remove multiple contact entries at once

### Changed
- Replaced individual contact detail edit pages with unified modal editor
- "Add contact detail" button changed to "Edit" button on Contact information card

### Removed
- Individual contact detail edit routes (`/people/:id/contact/new`, `/people/:id/contact/:index/edit`)

## [1.31.0] - 2026-01-09

### Added
- Slack links support for contacts - add direct DM links like `https://workspace.slack.com/archives/D08V2DLMQ13`
- Multiple Slack links can be added per person (e.g., different workspaces) using the label field

## [1.30.2] - 2026-01-09

### Changed
- Add activity modal: Description field now takes 2/3 width on desktop with taller input area (280px)
- Modal width increased to max-w-4xl for better proportions

## [1.30.1] - 2026-01-09

### Fixed
- Chat activity type now shows the correct MessageCircle icon instead of a generic circle in the timeline

### Changed
- Add activity modal redesigned with two-column layout for better UX
- Description field is now larger and prominently placed on the right, making it easier to add call/chat notes

## [1.30.0] - 2026-01-09

### Added
- "Recently contacted" section on Dashboard showing people with most recent activities

## [1.29.1] - 2026-01-09

### Added
- Sort people by "Last modified" date on the People page

## [1.29.0] - 2026-01-09

### Added
- Filter people by birth year on the People page
- Filter people by last modified date (7 days, 30 days, 90 days, 1 year) on the People page

## [1.28.0] - 2026-01-09

### Added
- "Year unknown" option for important dates (birthdays, etc.) when you don't know the year
- Dates with unknown year display without year and skip age calculation

## [1.27.2] - 2026-01-09

### Changed
- Teams in "Add work history" form are now sorted alphabetically

## [1.27.1] - 2026-01-09

### Changed
- Import and Export functionality now integrated directly into Settings Data tab (removed separate pages)
- Updated labels to use sentence case throughout Settings page

### Removed
- Separate Import and Export pages (`/settings/import`, `/settings/export`)

## [1.27.0] - 2026-01-09

### Changed
- Settings page reorganized into tabbed interface for better navigation
  - **Sync** tab: Calendar subscription and CardDAV sync settings
  - **Notifications** tab: Email and Slack notification preferences
  - **Data** tab: Import and export functionality
  - **Admin** tab: User approval, relationship types, and system actions (admin only)
  - **About** tab: Version information

## [1.26.3] - 2026-01-08

### Added
- Admins now receive an email notification when a new user registers and is waiting for approval

## [1.26.2] - 2026-01-08

### Fixed
- Dashboard now live-updates when creating, editing, or deleting contacts and teams (no hard reload needed)

## [1.26.1] - 2026-01-08

### Fixed
- Backend now properly stores HTML content for notes and activities (changed from `sanitize_textarea_field` to `wp_kses_post`)

## [1.26.0] - 2026-01-08

### Added
- Rich text editor for notes and activities with support for bold, italic, lists, and links
- TipTap-based editor with formatting toolbar

## [1.25.9] - 2026-01-08

### Fixed
- CardDAV now stores and uses client-provided URIs for contact lookups, enabling proper sync with Apple Contacts and other clients that use custom URI formats

## [1.25.8] - 2026-01-08

### Added
- `.well-known/carddav` auto-discovery endpoint for proper CardDAV client setup

## [1.25.7] - 2026-01-08

### Added
- Detailed CardDAV logging for create, update, and delete operations (includes person IDs)
- Enhanced auth logging for debugging intermittent failures

## [1.25.6] - 2026-01-08

### Fixed
- CardDAV authentication now uses `wp_verify_fast_hash()` for WordPress 6.8+ BLAKE2b hashing (`$generic$` prefix) with fallback to `wp_check_password()` for older versions
- Reverted custom password storage in favor of native WordPress Application Passwords

## [1.25.5] - 2026-01-08

### Changed
- CardDAV now uses its own password storage with standard WordPress hashing, bypassing SiteGround's custom `$generic$` hash format that couldn't be verified

### Fixed
- CardDAV authentication now works on SiteGround hosting

## [1.25.4] - 2026-01-08

### Fixed
- CardDAV authentication - directly validate against WP_Application_Passwords instead of wp_authenticate() which restricts app passwords to REST/XML-RPC requests

## [1.25.3] - 2026-01-08

### Fixed
- CardDAV authentication - use wp_authenticate() instead of wp_authenticate_application_password() which is only a filter callback

## [1.25.2] - 2026-01-08

### Fixed
- App password creation failing with "Invalid parameter(s): app_id" error - removed unnecessary app_id parameter

## [1.25.1] - 2026-01-08

### Added
- Time field for activities - activities now support recording both date and time
- Activity form defaults to current date and time
- Timeline displays activity time alongside date (e.g., "Yesterday at 14:30", "Jan 5, 2026 at 09:00")
- Relative time display now correctly uses combined date+time (e.g., "30 minutes ago" instead of "about 10 hours ago")

## [1.25.0] - 2026-01-08

### Added
- CardDAV server for bidirectional contact sync with Apple Contacts, Android (DAVx5), Thunderbird, and other CardDAV clients
- App Passwords management UI in Settings for secure CardDAV authentication
- PHP vCard export class for server-side vCard generation
- Sabre/DAV integration with custom backends for authentication, principals, and contacts
- Sync token support for efficient incremental synchronization
- CardDAV documentation with setup guides for all major platforms
- Composer dependency management with sabre/dav 4.7.0

### Technical Details
- CardDAV endpoint at `/carddav/` with full RFC 6352 compliance
- Uses WordPress native Application Passwords for authentication
- Sync tokens track changes per-user for efficient delta sync
- Respects existing access control (users only see their own contacts)

## [1.24.8] - 2026-01-07

### Changed
- Person detail page layout: Timeline now appears above Work history
- Person detail page layout: Addresses moved to sidebar, below Relationships

## [1.24.7] - 2026-01-07

### Added
- Click-to-upload logo on team detail page (hover over logo to see camera icon, click to upload)

## [1.24.6] - 2026-01-07

### Changed
- Major performance improvement: People list now loads significantly faster
- Deceased status (`is_deceased`) is now computed server-side and included in person REST responses
- Eliminated N+1 API queries when loading the People screen (was making one API call per person)

## [1.24.5] - 2026-01-07

### Changed
- Reminder card avatars now match the size of favorites and recently edited people (40px)

## [1.24.4] - 2026-01-07

### Added
- Phone number field on Add Person form with type selector (Mobile/Phone)
- vCard import on Add Person screen now properly imports phone numbers with correct type

### Fixed
- vCard parse endpoint now returns phone_type for proper mobile/phone distinction

## [1.24.3] - 2026-01-07

### Fixed
- vCard import now correctly handles phone numbers with multiple TYPE parameters (e.g., `TEL;type=CELL;type=VOICE;type=pref`)
- Phone type detection prioritizes meaningful types (CELL, MOBILE) over generic ones (VOICE, pref)

## [1.24.2] - 2026-01-07

### Changed
- Dashboard reminder cards now show the reminder title instead of the person name
- Related people avatars in reminder cards moved to the right side for a cleaner layout

## [1.24.1] - 2026-01-07

### Fixed
- Checkbox labels now properly toggle their associated checkboxes when clicked (PersonForm, DateForm)

## [1.24.0] - 2026-01-07

### Added
- Structured address fields: addresses now have separate fields for Street, Postal code, City, State/Province, and Country
- Dedicated Addresses section on person detail page with multi-line display format
- AddressForm component for adding and editing addresses with structured fields
- WP-CLI migration command `wp prm migrate addresses` to migrate existing single-line addresses to new format
- vCard import/export now uses structured address format (ADR property with all components)
- Google Contacts import now maps address components to structured fields
- Monica import now uses structured address fields

### Changed
- Removed "Address" option from contact detail types (addresses now have their own dedicated section)
- Addresses display format: Street / Postal code City / State, Country (each on own line)

## [1.23.0] - 2026-01-07

### Added
- New "Calendar link" contact type for Calendly, Cal.com, and similar scheduling links
- Calendar links display with a calendar icon and open in a new tab when clicked

## [1.22.5] - 2026-01-07

### Fixed
- Work history form: "Currently works here" label is now clickable to toggle the checkbox

## [1.22.4] - 2026-01-07

### Changed
- Email notifications: Removed calendar emoji from section headings (Today, Tomorrow, This week)
- Email notifications: Changed section headings from ALL CAPS to sentence case

## [1.22.3] - 2026-01-07

### Fixed
- Timeline: Edit button for activities now works - opens the activity modal with data prefilled for editing

## [1.22.2] - 2026-01-07

### Added
- Dashboard: Completing a todo now shows the same "Complete & log activity" option as on other screens

## [1.22.1] - 2026-01-07

### Changed
- Todos page now always shows recently completed todos (last 3 days) in a separate "Recently completed" section
- "Show all completed" button only appears when there are older completed todos
- Improved UI: recent completions always visible, older completions hidden by default

## [1.22.0] - 2026-01-07

### Added
- "Complete & log activity" option when completing todos - converts the todo into a timeline activity
- New CompleteTodoModal component that offers choice between just completing or logging as activity
- QuickActivityModal now accepts initialData prop to prefill form fields

### Changed
- When completing a todo, users are now prompted with options: "Just complete" or "Complete & log activity"
- The activity modal is prefilled with the todo content when converting to activity
- After logging the activity, the todo is automatically marked as complete

## [1.21.0] - 2026-01-07

### Added
- "Investments" section on person detail page showing teams they've invested in
- "Invested in" section on team detail page showing teams they've invested in
- New REST API endpoint `/stadion/v1/investments/{id}` to query reverse investor relationships

## [1.20.2] - 2026-01-07

### Fixed
- Investors field now saves and loads properly (changed from ACF relationship to post_object field type)
- Existing investors now appear when editing an team

## [1.20.1] - 2026-01-07

### Fixed
- Investor names now display correctly on team detail page (was showing "Team" instead of actual names)

## [1.20.0] - 2026-01-07

### Added
- New "Investors" field for teams allowing both people and teams to be listed as investors
- Investors section displayed on team detail page with links to people/teams
- Multi-select investor picker in team form with search

## [1.19.3] - 2026-01-07

### Added
- Todos are now included in email and Slack notifications alongside important dates
- Notifications show todos grouped by today, tomorrow, and rest of week with overdue indicators

## [1.19.2] - 2026-01-07

### Added
- New "Chat" activity type for logging chat/messaging interactions

## [1.19.1] - 2026-01-07

### Changed
- Dashboard todo card: moved due date to the right side for cleaner layout

## [1.19.0] - 2026-01-07

### Added
- vCard import on "Add new person" screen - drop a .vcf file to pre-fill the form
- New API endpoint `/stadion/v1/import/vcard/parse` to parse single vCard contact data

## [1.18.0] - 2026-01-07

### Changed
- Search is now a lightbox/modal instead of inline in the header
- Press ⌘K (Mac) or Ctrl+K (Windows/Linux) to open search from anywhere
- Search modal supports keyboard navigation (arrow keys and Enter to select)
- Search button in header shows keyboard shortcut hint

## [1.17.0] - 2026-01-07

### Added
- Teams can now have parent teams (hierarchical structure)
- Parent team selector in team form with searchable dropdown
- Subsidiaries section on team detail page showing child teams
- "Subsidiary of" link displayed on team header when team has a parent

## [1.16.1] - 2026-01-07

### Changed
- Todo due date now defaults to today when creating new todos

## [1.16.0] - 2026-01-07

### Added
- Collapsible search bar in header - opens on click for cleaner UI
- Quick Add menu (+) in header for creating new Person, Team, Todo, or Date
- Global Todo creation with person dropdown - accessible from header and Todos page
- "Add todo" button on Todos list page

### Changed
- Search results dropdown now positioned to the right for better UX

## [1.15.1] - 2026-01-07

### Fixed
- Navigation menu labels now always visible (were incorrectly hidden on mobile)

## [1.15.0] - 2026-01-07

### Added
- New Todos page accessible from the main navigation menu
- Dashboard now shows "Open todos" stat card (4th card in the stats row)
- Dashboard now displays open todos alongside upcoming reminders
- REST API endpoint `GET /stadion/v1/todos` to fetch all todos across all people
- Dashboard API now returns `open_todos_count` in stats

### Changed
- Dashboard layout reorganized: Row 1 has Upcoming reminders + Open todos, Row 2 has Favorites + Recently edited people
- Stats row now shows 4 cards (People, Teams, Events, Open todos)
- Todos page shows all open todos with ability to toggle completion, edit, and delete
- Todos are sorted by due date (earliest first), with completed todos at the bottom

## [1.14.8] - 2026-01-07

### Changed
- Todos now displayed in their own card in the right sidebar, above Relationships
- Todos removed from Timeline section (Timeline now only shows notes and activities)
- Todo card includes toggle, edit, and delete functionality
- Incomplete todos shown first (sorted by due date), completed todos at bottom

## [1.14.7] - 2026-01-07

### Changed
- Todos no longer display creation date (the "• Yesterday" line is removed)
- Only notes and activities show the date/time indicator

## [1.14.6] - 2026-01-07

### Fixed
- Fixed "Failed to update todo" error when updating todo metadata (due date, completion status) without changing content
- Fixed same issue in note updates
- `wp_update_comment` returns 0 when content is unchanged, which was incorrectly treated as an error

## [1.14.5] - 2026-01-07

### Changed
- Todos now display in their own section at the top of the timeline, separate from notes and activities
- Todos are ordered by due date (earliest first) instead of creation date
- Completed todos are shown at the bottom of the todos section
- Todos without due dates appear after those with due dates

## [1.14.4] - 2026-01-07

### Fixed
- Todos now correctly display on person timeline (was being excluded by comment filter)
- Fixed `exclude_from_regular_queries` filter to check for `type__in` in addition to `type` to prevent excluding our custom comment types from timeline queries

## [1.14.3] - 2026-01-07

### Added
- WordPress backend URLs now redirect to SPA frontend routes (e.g., `?post_type=person&p=291` → `/people/291`)

## [1.14.2] - 2026-01-07

### Fixed
- Notification time picker now rounds to nearest 5 minutes (browsers don't enforce step attribute)

## [1.14.1] - 2026-01-07

### Changed
- Notification time picker now uses 5-minute steps to match server cron frequency

## [1.14.0] - 2026-01-07

### Added
- Per-user cron jobs for precise notification timing at each user's preferred time
- Admin button to reschedule all user reminder cron jobs in Settings
- REST API endpoint `POST /stadion/v1/reminders/reschedule-cron` to reschedule all cron jobs
- User cron job cleanup when user is deleted via `delete_user` hook

### Changed
- Notification timing now uses individual cron jobs per user instead of single daily cron
- `update_notification_time` API endpoint now reschedules user's cron job automatically
- `get_cron_status` API endpoint now returns per-user cron status information
- Updated reminders documentation to reflect per-user cron architecture

### Deprecated
- `process_daily_reminders()` method - use `process_user_reminders($user_id)` instead

## [1.13.1] - 2026-01-04

### Added
- WP-CLI command `wp prm reminders trigger` to manually trigger daily reminders
- REST API endpoint `/stadion/v1/reminders/cron-status` to check cron job status

## [1.13.0] - 2026-01-04

### Added
- Enhanced timeline view with visual timeline design, date grouping, and icons
- Quick activity logging modal with activity type selector, date picker, and participant selection
- Todo system: person-specific todos with completion status and optional due dates
- Todo creation and editing modals
- Note creation modal
- Timeline utilities for date formatting, grouping, and activity type icons
- REST API endpoints for todos: GET, POST, PUT, DELETE `/stadion/v1/people/{id}/todos` and `/stadion/v1/todos/{id}`
- Todo comment type (`stadion_todo`) with meta fields: `is_completed` (boolean) and `due_date` (string)
- WP-CLI command `wp prm reminders trigger` to manually trigger daily reminders
- REST API endpoint `/stadion/v1/reminders/cron-status` to check cron job status

### Changed
- Timeline section now displays notes, activities, and todos in a unified view
- Timeline items are grouped by date (Today, Yesterday, This Week, Older)
- Activity types show appropriate icons (call, email, meeting, coffee, lunch, note)
- Completed todos are visually distinct with strikethrough and muted colors
- Overdue todos are highlighted in red
- Timeline endpoint now includes todos alongside notes and activities

## [1.12.2] - 2026-01-04

### Added
- Slack notification target configuration interface in Settings
- Ability to select multiple Slack channels and users for notifications
- REST API endpoints to fetch Slack channels/users and manage notification targets
- Support for sending notifications to multiple targets simultaneously

### Changed
- Simplified notification format: if a person's name appears in the date title (e.g., "Eva Douma's Birthday"), that name becomes the clickable link and the duplicate name below is removed
- Removed header "Your Important Dates - <date>" from Slack notifications

### Fixed
- Fixed Slack API calls to use POST instead of GET for conversations.list and users.list
- Fixed Slack data loading when Slack is already connected on page load
- Fixed checkbox interaction by adding proper cursor styling

## [1.12.1] - 2026-01-04

### Fixed
- Fixed Slack OAuth URL construction to properly pass client_id parameter
- Fixed Slack OAuth authorize endpoint to return JSON instead of redirect (REST API endpoints cannot use wp_redirect)

## [1.12.0] - 2026-01-04

### Added
- Slack OAuth 2.0 integration replacing webhook-based integration
- OAuth flow with "Connect Slack" button in Settings
- Slack Web API support for messaging channels and users directly
- Slash command `/stadion` to view recent reminders in Slack
- Automatic Slack user ID mapping for direct messaging
- Slack workspace name display in Settings
- Event subscription endpoint for Slack URL verification

### Changed
- Slack notifications now use Web API (`chat.postMessage`) instead of incoming webhooks
- Slack connection status shown in Settings instead of webhook URL input
- Legacy webhook support maintained for backward compatibility during migration

### Technical Details
- New REST API endpoints: `/stadion/v1/slack/oauth/authorize`, `/stadion/v1/slack/oauth/callback`, `/stadion/v1/slack/disconnect`, `/stadion/v1/slack/commands`, `/stadion/v1/slack/events`
- User meta keys: `stadion_slack_bot_token`, `stadion_slack_workspace_id`, `stadion_slack_workspace_name`, `stadion_slack_user_id`
- Requires WordPress constants: `STADION_SLACK_CLIENT_ID`, `STADION_SLACK_CLIENT_SECRET`, `STADION_SLACK_SIGNING_SECRET`

## [1.11.4] - 2026-01-04

### Changed
- Changed all Title Case text to Sentence case across the entire app for consistency (e.g., "First Name" → "First name", "Add Person" → "Add person", "Save Changes" → "Save changes")

## [1.11.3] - 2026-01-04

### Changed
- Updated dashboard text labels for consistency: "Upcoming Reminders" → "Upcoming reminders", "Recent People" → "Recently edited people", "Total People" → "Total people", "Important Dates" → "Events"
- Updated "View all" links to be more descriptive: "View all reminders" and "View all people"

## [1.11.2] - 2026-01-04

### Changed
- Dashboard card headers now display appropriate icons (Star for Favorites, Calendar for Upcoming Reminders, Users for Recent People)
- Removed star icons from individual favorite items in the Favorites section (star icon now only shown in header)

## [1.11.1] - 2026-01-04

### Changed
- Search functionality now only searches People and Teams - dates removed from search as they have a dedicated Dates page

## [1.11.0] - 2026-01-04

### Added
- Daily digest reminder system - users receive one notification per day with dates for today, tomorrow, and rest of week
- Multi-channel notification support (Email and Slack)
- User preferences for enabling/disabling notification channels in Settings
- Slack webhook configuration with automatic testing
- Manual trigger button for reminders (admin only) in Settings → Administration
- REST API endpoints for notification channel management and manual triggering

### Changed
- Removed `reminder_days_before` field from important dates - all dates are now included in daily digest if they occur within 7 days
- Reminder emails now use daily digest format instead of individual per-date reminders
- Notification system refactored to use channel-based architecture for extensibility

### Removed
- `reminder_days_before` ACF field from important date post type
- Per-date reminder timing configuration

## [1.10.1] - 2026-01-04

### Fixed
- Fixed pre-selection of newly created person in relationship form - now waits for person to be loaded before selecting

## [1.10.0] - 2026-01-04

### Added
- Added seamless flow to add a new person from the relationship form
- "Add New Person" button appears below the person selector when creating a new relationship
- After creating a person from the relationship form, automatically returns to relationship form with new person pre-selected
- Cancel button in PersonForm now returns to relationship form when coming from relationship flow

## [1.9.2] - 2026-01-04

### Changed
- VCard import now adds to existing contact information instead of replacing it when updating contacts
- Email addresses, phone numbers, addresses, and URLs from VCard are merged with existing entries
- Work history entries are also merged instead of replaced
- Duplicate entries are prevented by checking contact_type + contact_value combinations

## [1.9.1] - 2026-01-04

### Fixed
- VCard import now always imports photos, even when updating existing contacts that already have a photo
- Existing photos are replaced with imported photos to ensure VCard data takes precedence

## [1.9.0] - 2026-01-04

### Added
- Added ability to delete user accounts from the admin approval screen
- Delete button available for both unapproved/denied users and approved users
- When a user is deleted, all their related data (people, teams, dates) is automatically deleted
- Added WordPress hook to clean up user posts when user is deleted via any method

### Changed
- User deletion now permanently removes all associated CRM data

## [1.8.1] - 2026-01-04

### Fixed
- Fixed approval screen display for unapproved users - now shows a properly styled "Account Pending Approval" screen instead of an error
- Changed `/stadion/v1/user/me` endpoint permission callback to allow logged-in users (not just approved) so approval status can be checked

## [1.8.0] - 2026-01-04

### Changed
- Renamed "Teams" to "Teams" throughout the user interface
- Updated all user-facing labels, navigation items, page titles, and form labels
- Post type slug (`team`) and API endpoints (`/wp/v2/teams`) remain unchanged for backward compatibility
- Updated documentation to reflect the new terminology

## [1.7.1] - 2026-01-04

### Changed
- Contact information now always displays in a fixed order: Email, Phone numbers, Addresses, Other

## [1.7.0] - 2026-01-04

### Added
- Added support for Bluesky and Threads social links
- Bluesky and Threads icons appear after Twitter/X in the social icons order

### Changed
- Updated social icons display order: LinkedIn, Twitter/X, Bluesky, Threads, Instagram, Facebook, Website

## [1.6.8] - 2026-01-04

### Changed
- Social icons now always display in a fixed order: LinkedIn, Twitter/X, Instagram, Facebook, Website

## [1.6.7] - 2026-01-04

### Changed
- Replaced LinkedIn icon with custom SVG using official LinkedIn brand icon

## [1.6.6] - 2026-01-04

### Changed
- Replaced social icons with Simple Icons from @icons-pack/react-simple-icons
- Using Simple Icons for Facebook, Instagram, and Twitter/X
- LinkedIn and Website icons remain from Lucide React (Simple Icons doesn't include LinkedIn in this package version)

## [1.6.5] - 2026-01-04

### Fixed
- Replaced Lucide React social icons with Font Awesome solid icons from react-icons for proper solid/filled appearance
- Added react-icons package dependency

## [1.6.4] - 2026-01-04

### Changed
- Increased spacing above social icons (changed from mt-2 to mt-4)
- Changed social icons from outline to solid fill style

## [1.6.3] - 2026-01-04

### Fixed
- Increased spacing between lines in profile header section (changed from space-y-2 to space-y-3)

## [1.6.2] - 2026-01-04

### Changed
- Social icons moved below tags/labels in the profile header
- Increased spacing between lines in the profile header section
- Increased profile photo size by ~17% (from 96px to 112px)

## [1.6.1] - 2026-01-04

### Changed
- Social links (Facebook, LinkedIn, Instagram, Twitter/X, Website) are now displayed in the profile header bar alongside the person's name and picture
- Social links appear as icons on one line without labels
- Social links are no longer shown in the contact information section

## [1.6.0] - 2026-01-04

### Changed
- Social links (Facebook, LinkedIn, Instagram, Twitter/X, Website) are now grouped together and displayed as icons in a row underneath a "Social Links:" label
- Social link icons are clickable and use brand colors (Facebook blue, LinkedIn blue, Instagram pink, Twitter blue)
- Social links no longer show the full URL text, only the icon

## [1.5.3] - 2026-01-04

### Changed
- WhatsApp icon is now always visible (not just on hover) and displayed in WhatsApp green after phone numbers

## [1.5.2] - 2026-01-04

### Fixed
- Fixed missing import for `useQueryClient` in ContactDetailForm component

## [1.5.1] - 2026-01-04

### Changed
- WhatsApp links now use `https://wa.me/` format instead of `whatsapp:` protocol

## [1.5.0] - 2026-01-04

### Added
- Confirmation dialog when deleting relationships - asks if inverse relationship should also be deleted
- Automatic Gravatar sideloading when adding email address to person without an image

### Changed
- Relationship deletion now gives user control over inverse relationship deletion
- Email addresses added to people without images will automatically check for and load Gravatar

## [1.4.9] - 2026-01-04

### Fixed
- Fixed critical error when creating/deleting relationships via REST API
- Fixed handling of WP_Post object parameter from REST API hooks

## [1.4.8] - 2026-01-04

### Fixed
- Fixed bug where sibling relationships weren't creating inverse relationships automatically
- Improved normalization of inverse relationship type IDs to handle different ACF return formats
- Added fallback for symmetric relationships when inverse mapping is missing
- Added REST API hooks to ensure inverse sync happens

## [1.4.7] - 2026-01-04

### Changed
- Changed team logo backgrounds from gray to white for better visibility

## [1.4.6] - 2026-01-04

### Changed
- Increased team logo size in work history from 10x10 to 20x20 (2x bigger)
- Increased team logo size on team detail page from 16x16 to 24x24 (1.5x bigger)

## [1.4.5] - 2026-01-04

### Changed
- Changed team logo display from `object-cover` to `object-contain` so logos are fully visible without cropping
- Added light gray background to team logo containers for better visibility

## [1.4.4] - 2026-01-04

### Changed
- Changed "Register For This Site" notice text to "Register for Stadion"
- No longer hiding the register notice (now displays with updated text)

## [1.4.3] - 2026-01-04

### Changed
- Changed registration page title to "Register for Stadion"
- Changed login page title to "Log in to Stadion"
- Changed lost password page title to "Lost your password for Stadion?"
- Added left border color (#d97706) and 20px top margin to notice.info.message divs

## [1.4.2] - 2026-01-04

### Changed
- Modified registration confirmation message to include approval notice: "Your account is then subject to approval."
- Hidden "Register For This Site" notice on registration page

## [1.4.1] - 2026-01-04

### Changed
- Removed Administration section from Settings page (no longer needed)
- Renamed Configuration section to Administration
- Moved user approval interface to frontend Settings page (Administration section, admin only)
- Added Export Data sub-section to Settings page Data section
- Export supports vCard (.vcf) and Google Contacts CSV formats
- Added back buttons to Import and Export sub-sections

### Removed
- Administration section with WordPress admin links (moved functionality to frontend)

## [1.4.0] - 2026-01-04

### Added
- User approval system - new users default to "Stadion User" role but require admin approval before accessing the system
- Admin interface for approving/denying users:
  - Approval status column in users list
  - Bulk approve/deny actions
  - Individual approve/deny actions in user row
  - Email notification sent when user is approved
- Frontend approval check - unapproved users see a message instead of accessing the app
- Approval status included in user API response

### Changed
- Default role for new registrations is now "Stadion User" instead of Subscriber
- All REST API endpoints now check approval status before allowing access
- Access control system blocks unapproved users from viewing any data
- Users are marked as unapproved by default when registered

## [1.3.1] - 2026-01-04

### Added
- Custom "Stadion User" role automatically created on theme activation
- Role has minimal permissions: can create/edit/delete their own people and teams, upload files
- Role cannot access WordPress admin settings, manage users, or install plugins/themes
- Role is automatically removed on theme deactivation (users reassigned to Subscriber)

## [1.3.0] - 2026-01-04

### Removed
- Removed sharing functionality - the `shared_with` ACF field has been removed from all post types (person, team, important_date)
- Users can now only see posts they created themselves
- Removed sharing tab from person fields in ACF
- Removed all sharing-related logic from access control, reminders, and import classes
- Updated documentation to reflect removal of sharing functionality

### Changed
- Access control simplified - users can only access posts they authored
- Reminder notifications now only go to post authors (no longer includes shared users)

## [1.2.7] - 2026-01-04

### Changed
- Administrators are now restricted on the frontend - they can only see and access people/teams/dates they created themselves
- Administrators still have full access in the WordPress admin area for system management
- This ensures data privacy is maintained even for administrators when using the frontend React SPA

## [1.2.6] - 2026-01-04

### Fixed
- Person and team deletion now properly redirects to list page after successful deletion
- Added error handling for deletion operations with user feedback
- Trashed people and teams can no longer be accessed - users are automatically redirected to the list page
- Access control now filters out trashed posts in REST API responses
- Deletion now uses force delete to permanently remove items instead of moving to trash

## [1.2.5] - 2026-01-04

### Changed
- Hide button label text on mobile devices for buttons with icons and labels to improve mobile UI space efficiency
- Button labels are now visible on medium screens and larger (768px+)
- Affects all action buttons, navigation links, and form buttons throughout the interface

## [1.2.4] - 2026-01-04

### Changed
- Contact information rows now highlight with a subtle background color when hovering over the edit/delete buttons for better visual feedback

## [1.2.3] - 2026-01-04

### Added
- vCard export: Export individual person contacts as vCard (.vcf) files
- Export button in PersonDetail page to download contact as vCard
- vCard export includes: name, nickname, email, phone, mobile, address, website, social media links, team, job title, and birthday
- Compatible with Apple Contacts, Outlook, Android, and other vCard-compatible applications

## [1.2.2] - 2026-01-04

### Added
- Comprehensive documentation covering all system components:
  - `docs/data-model.md` - Post types, taxonomies, and ACF field definitions
  - `docs/access-control.md` - Row-level security system documentation
  - `docs/rest-api.md` - Complete API endpoint reference
  - `docs/frontend-architecture.md` - React SPA structure and patterns
  - `docs/ical-feed.md` - Calendar subscription system
  - `docs/reminders.md` - Email notification system
  - `docs/family-tree.md` - Family tree visualization feature

### Changed
- Updated `docs/import.md` with Google Contacts duplicate detection feature
- Updated `docs/architecture.md` with documentation index linking to all docs

## [1.2.1] - 2026-01-04

### Fixed
- Google Contacts import: Fixed duplicate detection not finding existing contacts due to access control filter interference

## [1.2.0] - 2026-01-04

### Added
- Google Contacts import: Duplicate detection with user choice for each match
- When a contact in the CSV matches an existing person by name, users can choose to:
  - **Update existing**: Merge the CSV data into the existing person (default)
  - **Create new**: Import as a new person (for different people with the same name)
  - **Skip**: Don't import this contact at all
- Duplicate resolution UI shows both CSV data and existing contact details including photo
- Backend returns potential duplicates during validation with existing person details

## [1.1.6] - 2026-01-04

### Added
- Google Contacts import now sideloads profile photos from Google Photos URLs
- Photos are downloaded and set as the person's featured image
- Photo count shown in validation summary and import results

## [1.1.5] - 2026-01-04

### Fixed
- Google Contacts import now supports both old and new Google CSV export formats
- Added support for "First Name"/"Last Name" columns (new format) alongside "Given Name"/"Family Name" (old format)
- Added support for "Team Name"/"Team Title" columns (new format) alongside "Team 1 - Name"/"Team 1 - Title" (old format)
- Added support for "E-mail X - Label"/"Phone X - Label" columns (new format) alongside "E-mail X - Type"/"Phone X - Type" (old format)
- Added support for `--MM-DD` birthday format (dates without year)
- Added Team Department import (appended to job title)
- Improved label formatting to handle Google's special prefixes (e.g., "* Other", "* Work")

## [1.1.4] - 2026-01-04

### Fixed
- Fixed "acf[gender] is not one of..." validation error when editing contact details, work history, or relationships for people without a gender set
- Added `sanitizePersonAcf()` utility function to properly handle empty enum fields and ensure repeater arrays

## [1.1.3] - 2026-01-04

### Changed
- Performance: Implemented conditional class loading - PHP classes are now only loaded when needed
- Added SPL autoloader for on-demand class file loading
- Core classes (Post Types, Taxonomies, Access Control) load on every request
- REST API and Import classes only load for REST requests
- Reminders class only loads for admin and cron contexts
- iCal Feed class loads early for feed requests with optimized early return

## [1.1.2] - 2026-01-04

### Changed
- DRY refactor: Created shared `src/utils/formatters.js` utility module
- Added `decodeHtml()`, `getTeamName()`, `getPersonName()`, and `getPersonInitial()` utility functions
- Removed 7 duplicate `decodeHtml` function definitions across codebase
- All team and person name display now uses consistent utility functions

## [1.1.1] - 2026-01-04

### Fixed
- Team names now properly decode HTML entities (e.g., "Twynstra &amp; Gudde" now displays as "Twynstra & Gudde")
- Fixed on People list, Teams list, Team detail page, and Person detail work history

## [1.1.0] - 2026-01-04

### Added
- vCard import: Import contacts from vCard (.vcf) files exported from Apple Contacts, Outlook, Android, or any vCard-compatible app
- Google Contacts import: Import contacts from Google Contacts CSV export files
- Import page: New tabbed interface for selecting between vCard, Google Contacts, and Monica CRM import methods
- Both imports support: names, nicknames, phone numbers, emails, addresses, websites/social media, teams with job titles, birthdays, notes, and photos (vCard only)
- Duplicate detection: Contacts with matching names are updated instead of duplicated
- Multi-contact support: vCard files containing multiple contacts are fully supported

### Changed
- Import settings page now has a tabbed interface to switch between import methods
- Import page shows helpful instructions for Google Contacts export

## [1.0.123] - 2026-01-04

### Changed
- Settings page: Moved Import functionality to a dedicated submenu page at `/settings/import`
- Settings page: Added "Data" section with link to Import page

### Removed
- Settings page: Removed "Account" section (profile link already in user menu)
- Settings page: Removed "Session" section with Log Out button (already in sidebar)

## [1.0.122] - 2026-01-04

### Changed
- Settings page: Administration and Configuration sections now only visible to administrators
- Relationship Types page: Non-admin users now see "Access Denied" message instead of the management interface
- About section: Now displays the actual theme version from style.css

### Added
- Disabled WordPress admin color scheme picker for all users
- Disabled application passwords for improved security

## [1.0.121] - 2026-01-04

### Fixed
- Dashboard statistics now respect access control: new users see only their own people/teams/dates counts, not totals from all users
- Fixed `wp_count_posts()` bypassing access control by using `get_accessible_post_ids()` for non-admin users

## [1.0.120] - 2026-01-04

### Added
- Relationships panel: Deceased people now show † symbol next to their name
- Family Tree: Deceased people now show † symbol next to their name
- Family Tree: Deceased people have muted gray styling (border, text, placeholder)

## [1.0.119] - 2026-01-04

### Added
- Stadion favicon now displays on the WordPress login page

## [1.0.118] - 2026-01-04

### Fixed
- Login button now properly uses Stadion amber colors (overrides WordPress defaults)
- Added more margin above the login button for better spacing

## [1.0.117] - 2026-01-04

### Added
- Custom Stadion-branded WordPress login page with amber theme colors
- Login page displays Stadion logo and name
- Users are redirected to homepage after successful login

## [1.0.116] - 2026-01-04

### Changed
- Event names now use full names instead of first names only (e.g., "Joost de Valk's Birthday" instead of "Joost's Birthday")
- Updated auto-title generation for important dates to use full names
- Updated Monica import to use full names for birthdays, special dates, and life events

## [1.0.115] - 2026-01-04

### Added
- AGENTS.md: Added production deployment instructions (Rule 5)
- AGENTS.md: Added production server details for automated deployments

## [1.0.114] - 2026-01-04

### Fixed
- Photo uploads now use properly named files based on person/team name instead of original filename
- New REST API endpoints: `/stadion/v1/people/{id}/photo` and `/stadion/v1/teams/{id}/logo/upload`
- Files are saved as `{sanitized-name}.{ext}` (e.g., `john-doe.jpg`) for consistent file paths

## [1.0.113] - 2026-01-04

### Changed
- Rebranded application from "Koinastra" to "Stadion" across all user-facing text
- Updated theme name, description, email notifications, and documentation

## [1.0.112] - 2026-01-04

### Added
- iCal calendar feed: Subscribe to important dates from any calendar app (Apple Calendar, Google Calendar, Outlook)
- iCal feed authentication: Secure token-based URLs for private calendar subscriptions
- Settings: Calendar subscription section with feed URL, copy button, and regenerate token option
- REST API endpoints: `/stadion/v1/user/ical-url` and `/stadion/v1/user/regenerate-ical-token`
- Clickable events: Calendar events link directly to the related person's detail page
- Recurring dates: Dates marked as recurring automatically repeat yearly in the feed

## [1.0.111] - 2024-12-19

### Changed
- Moved "View Family Tree" button to top right of profile header card
- Removed "View Family Tree" button from relationships card

## [1.0.110] - 2024-12-19

### Changed
- Family Tree: Disabled physics, manually reposition spouses after layout
- Family Tree: Spouses are now placed 120px apart (60px from center each)
- Family Tree: More reliable spouse positioning that doesn't conflict with hierarchical layout

## [1.0.109] - 2024-12-19

### Changed
- Family Tree: Much stronger spouse attraction - spouse edges 50px, parent-child 300px
- Family Tree: Spring constant increased to 0.2 (4x stronger)
- Family Tree: Node distance reduced to 100px to allow closer positioning
- Family Tree: 300 stabilization iterations for better settling

## [1.0.108] - 2024-12-19

### Changed
- Family Tree: Stronger spouse attraction - spouse edges 80px, parent-child edges 200px
- Family Tree: Increased spring constant (0.05) for stronger edge attraction
- Family Tree: Increased stabilization iterations (200) for better settling

## [1.0.107] - 2024-12-19

### Changed
- Family Tree: Enabled physics simulation to better position spouses next to each other
- Family Tree: Spouse edges have shorter preferred length (100px) to pull partners together
- Family Tree: Uses hierarchical repulsion to maintain levels while optimizing positions

## [1.0.106] - 2024-12-19

### Changed
- Family Tree: Nodes are now 1.5x bigger (size 45 instead of 30)
- Family Tree: Generation levels now calculated relative to the start person
- Family Tree: Parents at level -1, grandparents -2, children +1, etc.
- Family Tree: Spouses/partners correctly placed on same level via BFS traversal
- Family Tree: Increased spacing between nodes and levels for cleaner layout
- Family Tree: Changed sort method to 'hubsize' for better spouse positioning

## [1.0.105] - 2024-12-19

### Changed
- Family Tree: All nodes now same size (placeholder with initials for people without photos)
- Family Tree: All lines are now straight instead of curved
- Family Tree: Spouses/partners are now on the same level (generation)
- Family Tree: Labels always appear below the circle

## [1.0.104] - 2024-12-19

### Added
- Family Tree: Partner relationships now also shown as spouse connections

## [1.0.103] - 2024-12-19

### Added
- Family Tree: Spouse and lover relationships now shown with pink dashed lines
- Family Tree: Spouses/lovers appear connected horizontally in the tree

## [1.0.102] - 2024-12-19

### Changed
- Family Tree: Switched from react-d3-tree to vis.js (vis-network) for visualization
- Family Tree: Now properly supports multiple parents per child (true family tree structure)
- Family Tree: Hierarchical layout with parents above children
- Family Tree: Interactive zoom, pan, and click-to-navigate functionality
- Family Tree: Nodes show name, gender symbol, age, and birth date

### Added
- vis-network and vis-data packages for graph visualization

### Removed
- react-d3-tree package (replaced by vis.js)
- PersonNode component (vis.js handles node rendering)

## [1.0.101] - 2024-12-19

### Changed
- Family Tree: Reverted to individual person nodes (removed couple merging)
- Family Tree: Simplified tree building - shows primary lineage from eldest ancestor
- Family Tree: Removed virtual root - single tree from eldest ancestor down

### Fixed
- Family Tree: No more empty node at top of tree
- Family Tree: Each person shown as individual node (no incorrect parent-child relationships)

### Known Limitations
- Due to react-d3-tree's single-parent hierarchy, children connect to only one parent
- The tree shows the primary lineage; other parents appear but children only connect once

## [1.0.100] - 2024-12-19

### Changed
- Family Tree: Parents who share children are now shown as couples ("Person & Partner")
- Family Tree: Couple nodes show both photos side-by-side
- Family Tree: Properly hides virtual root node when multiple lineages exist
- Family Tree: Children branch from the couple instead of individual parents

### Fixed
- Family Tree: Both parents now appear in the tree (as a couple unit)
- Family Tree: Virtual root no longer shows as empty node

## [1.0.99] - 2024-12-19

### Fixed
- Family Tree: Fixed inverted getParents/getChildren logic
- Family Tree: Relationship type describes WHO the neighbor is (not the person's role)
- Family Tree: If person has "parent" relationship to neighbor, neighbor IS their parent
- Family Tree: Tree now correctly shows parents above children

## [1.0.98] - 2024-12-19

### Changed
- Family Tree: Complete rewrite of tree building algorithm with clear two-phase approach
- Family Tree: Phase 1 collects all relevant family members (ancestors + their siblings, descendants)
- Family Tree: Phase 2 builds tree from root ancestors downward
- Family Tree: Clean helper functions (getParents, getChildren, getSiblings, findRoots)
- Family Tree: Properly handles multiple lineages with virtual root
- Family Tree: Each person included only once in tree
- Family Tree: Removed complex legacy logic and excessive comments

## [1.0.97] - 2024-12-19

### Fixed
- Family Tree: Fix adjacency list to use correct inverse relationship types
- Family Tree: When edge is "parent", reverse edge should be "child" (and vice versa)
- Family Tree: Fix tree hierarchy so parents appear above children (not inverted)
- Family Tree: Ensure siblings are correctly identified as children of same parent

## [1.0.96] - 2024-12-19

### Fixed
- Family Tree: Refactor findUltimateAncestor to collect ALL ancestors and find eldest by birth date
- Family Tree: Use BFS traversal to find all ancestors (not just those with no parents)
- Family Tree: Ensure current person is included in tree and verify inclusion
- Family Tree: Tree now flows from eldest ancestor (top) down to current person and all descendants

## [1.0.95] - 2024-12-19

### Fixed
- Family Tree: Find oldest ancestor by birth date when multiple people have no parents
- Family Tree: Include siblings in tree visualization (children of same parents)
- Family Tree: Sort siblings by birth date (oldest first)
- Family Tree: Ensure tree flows from oldest (top) to youngest (bottom)

## [1.0.94] - 2024-12-19

### Fixed
- Family Tree: Auto-center and auto-zoom tree on initial render
- Family Tree: Remove blue connector dots, center nodes on connector points
- Family Tree: Fix children ordering - ensure oldest appears first (leftmost)
- Family Tree: Position nodes so connector lines connect to center-top of cards

## [1.0.93] - 2024-12-19

### Changed
- Family Tree: Switched back to react-d3-tree from react-family-tree
- Family Tree: Rewrote TreeVisualization component to use react-d3-tree
- Family Tree: Updated PersonNode to work with foreignObject rendering
- Family Tree: Configured vertical orientation with proper spacing
- Family Tree: Added zoom and pan controls

## [1.0.92] - 2024-12-19

### Fixed
- Family Tree: Center nodes on connector points by offsetting by half node size
- Family Tree: Add padding to container so connectors above nodes are visible
- Family Tree: Ensure connecting lines align with center of person blocks

## [1.0.91] - 2024-12-19

### Fixed
- Family Tree: Separate node display size from spacing (160x100 display, 220x140 spacing)
- Family Tree: Increase spacing between nodes for visible connecting lines
- Family Tree: Reverse children order to compensate for library's rendering order
- Family Tree: Ensure oldest person appears at top of tree

## [1.0.90] - 2024-12-19

### Fixed
- Family Tree: Sort children by birth date (oldest first) in tree builder
- Family Tree: Increase node dimensions (180x120) for better spacing and visibility
- Family Tree: Sort children when building relationships to ensure correct order

## [1.0.89] - 2024-12-19

### Fixed
- Family Tree: Fix node positioning using transform translate instead of absolute positioning
- Family Tree: Library calculates positions using left/top multiplied by half dimensions
- Family Tree: Add absolute positioning class to PersonNode for proper rendering

## [1.0.88] - 2024-12-19

### Fixed
- Family Tree: Prevent duplicate relations in parents/children/siblings arrays
- Family Tree: Added comprehensive validation before rendering
- Family Tree: Create deep copy of nodes array for immutability
- Family Tree: Added detailed logging of node structure for debugging
- Family Tree: Better error handling when root node not found

## [1.0.87] - 2024-12-19

### Fixed
- Family Tree: Filter relations to only include IDs that exist in nodes array
- Family Tree: Prevent library errors from referencing non-existent node IDs
- Family Tree: Added validation to ensure all relation IDs are valid
- Family Tree: Added debugging logs to help diagnose issues

## [1.0.86] - 2024-12-19

### Fixed
- Family Tree: Added comprehensive validation and normalization of node structure
- Family Tree: Ensure all relation objects have valid id and type properties
- Family Tree: Filter out any invalid nodes before passing to library
- Family Tree: Normalize all IDs to strings in relations

## [1.0.85] - 2024-12-19

### Fixed
- Family Tree: Fixed "Cannot read properties of undefined (reading 'find')" error
- Family Tree: Ensure all arrays (parents, children, siblings) are always initialized
- Family Tree: Added defensive checks to prevent undefined array access
- Family Tree: Final validation pass to ensure all nodes have required arrays

## [1.0.84] - 2024-12-19

### Fixed
- Family Tree: Convert IDs to strings (react-family-tree expects string IDs, not numbers)
- Family Tree: Added better error handling and logging for debugging
- Family Tree: Prevent duplicate nodes in flat nodes array
- Family Tree: Improved validation of node structure before processing

## [1.0.83] - 2024-12-19

### Fixed
- Family Tree: Fixed JavaScript error "Cannot read properties of undefined (reading 'length')"
- Family Tree: Added proper null/undefined checks in tree traversal
- Family Tree: Ensure children array always exists (even if empty) for react-family-tree compatibility

## [1.0.82] - 2024-12-19

### Changed
- Family Tree: Switched from react-d3-tree to react-family-tree library
- Family Tree: Now correctly displays oldest ancestors at top, youngest descendants at bottom
- Family Tree: Updated TreeVisualization and PersonNode components for new library API

## [1.0.81] - 2024-12-19

### Fixed
- Family Tree: Ensured tree builds downward from ultimate ancestor (oldest person)
- Family Tree: Ultimate ancestor (oldest, no parents) now appears at top of tree
- Family Tree: All descendants appear below, maintaining proper hierarchy

## [1.0.80] - 2024-12-19

### Fixed
- Family Tree: Fixed duplicate people appearing in tree
- Family Tree: Changed logic to traverse up to find ultimate ancestor, then build tree downward
- Family Tree: Prevents cycles and ensures each person appears only once

## [1.0.79] - 2024-12-19

### Fixed
- Family Tree: Simplified to only show parent/child relationships (ignores niece/nephew/aunt/uncle)
- Family Tree: Fixed hierarchy - parents now correctly appear above root person
- Family Tree: Fixed multiple parents display - all parents now show as siblings at top level
- Family Tree: Corrected relationship direction logic

## [1.0.78] - 2024-12-19

### Fixed
- Family Tree: Fixed hierarchy display - parents now appear above root, children below
- Family Tree: Fixed name truncation by increasing node width and using break-words
- Family Tree: Fixed relationship direction logic (child relationship means parent of root)
- Family Tree: Improved tree structure to show proper up/down hierarchy

## [1.0.77] - 2024-12-19

### Changed
- Family Tree: Increased person node size to fully display gender icon
- Family Tree: Added date of birth display in dd-mm-yyyy format on person nodes
- Family Tree: Improved node spacing and layout

## [1.0.76] - 2024-12-19

### Fixed
- Family Tree: Fixed "Unknown" node names by properly extracting person names from various data formats
- Family Tree: Fixed relationship parsing to handle REST API expanded relationship format (relationship_slug field)
- Family Tree: Improved age calculation from birth_date field
- Family Tree: Added better error handling and debugging

## [1.0.75] - 2024-12-19

### Added
- Family Tree visualization: New family tree feature to visualize family relationships
- Family Tree page: Accessible from person detail page, shows hierarchical family tree
- Tree visualization component: Interactive tree with zoom, pan, and node navigation
- Person nodes: Display person photos, names, ages, and gender symbols in tree
- Tree builder utilities: Builds family tree structure from relationship data
- Family relationship filtering: Automatically filters to show only family relationships (parent, child, sibling, etc.)

### Changed
- Person Detail page: Added "View Family Tree" button in Relationships section

## [1.0.74] - 2024-12-19

### Fixed
- JavaScript error: Fixed "data is not defined" error when saving relationships
- Gender-dependent inverse resolution: Fixed logic to correctly resolve aunt/uncle → niece/nephew based on related person's gender
- Inverse mapping: Aunt can now correctly map to either Niece or Nephew depending on the related person's gender

### Changed
- Gender resolution: When source type is gender-dependent (aunt/uncle), inverse is resolved to target group (niece/nephew) based on related person's gender

## [1.0.73] - 2024-12-19

### Added
- Default relationship configurations: System now ships with pre-configured inverse mappings and gender-dependent settings
- Restore defaults button: Added "Restore Defaults" button in Relationship Types settings page
- REST API endpoint: `/stadion/v1/relationship-types/restore-defaults` to restore default configurations
- Automatic setup: Default configurations are applied when relationship types are first created

### Changed
- Relationship type initialization: Now automatically sets up inverse mappings and gender-dependent groups on first run

## [1.0.72] - 2024-12-19

### Added
- Gender-dependent relationship types: Support for gender-aware inverse relationship resolution
- ACF fields: Added `is_gender_dependent` and `gender_dependent_group` fields to relationship types
- Automatic gender resolution: System automatically resolves gender-dependent types (e.g., aunt/uncle → niece/nephew) based on related person's gender
- Helper functions: `resolve_gender_dependent_inverse()`, `get_types_in_gender_group()`, `infer_gender_type_from_group()`

### Changed
- Inverse relationship sync: Now checks for gender-dependent types and resolves to correct specific type
- Relationship type configuration: Can now mark types as gender-dependent and assign them to groups

## [1.0.71] - 2024-12-19

### Added
- Documentation: Created comprehensive docs/ folder with relationship system documentation
- docs/relationships.md: Complete guide to how bidirectional relationships work
- docs/relationship-types.md: Configuration guide for relationship types and inverse mappings
- docs/architecture.md: Technical architecture documentation with extension points
- README.md: Added links to documentation

## [1.0.70] - 2024-12-19

### Changed
- Relationship Types page: Inverse relationship type selector is now searchable dropdown
- Relationship Types page: Inverse selector includes the type itself (e.g., "Acquaintance" can have "Acquaintance" as inverse)
- Relationship Types page: Improved UX with searchable dropdown similar to person selector

## [1.0.69] - 2024-12-19

### Added
- Settings: New Relationship Types management page accessible from Settings
- Relationship Types page: Edit relationship type names and inverse relationships from the frontend
- Relationship Types page: Create new relationship types with inverse mappings
- Relationship Types page: Delete relationship types
- REST API: Added ACF field support for relationship_type taxonomy terms

## [1.0.68] - 2024-12-19

### Changed
- Inverse relationships: Moved inverse relationship mappings from hardcoded PHP array to ACF taxonomy field
- Relationship types now have an "Inverse Relationship Type" field that can be configured in WordPress admin
- Removed hardcoded `$inverse_mappings` array from `STADION_Inverse_Relationships` class

## [1.0.67] - 2024-12-19

### Fixed
- Monica import: Gender field is now properly imported from Monica CRM SQL exports (maps M→male, F→female, O→prefer_not_to_say)

## [1.0.66] - 2024-12-19

### Added
- Person form: Added gender field with dropdown selection (Male, Female, Non-binary, Other, Prefer not to say)
- Person detail: Gender symbol (♂/♀/⚧) now displays left of age
- Relationships: Automatic bidirectional relationship synchronization - when a relationship is created/updated/deleted from person A to person B, the inverse relationship is automatically created/updated/deleted from B to A
- Inverse relationship mappings for all relationship types (e.g., Parent ↔ Child, Boss ↔ Subordinate, Spouse ↔ Spouse)

### Changed
- Person form: Gender field changed from text input to select dropdown
- Cache invalidation: Related person cache is now invalidated when relationships are updated, ensuring UI reflects inverse relationships immediately

## [1.0.65] - 2024-12-19

### Changed
- Person detail: Contact information section is now hidden for deceased people

## [1.0.64] - 2024-12-19

### Added
- People list: Deceased people now show † next to their name

## [1.0.63] - 2024-12-19

### Added
- Person detail: For deceased people, shows † next to their name
- Person detail: Displays death date and age at death instead of current age for deceased people
- Person detail: "Died" date type now displays † as its icon

## [1.0.62] - 2024-12-19

### Changed
- Teams list: Teams are now sorted alphabetically by name

## [1.0.61] - 2024-12-19

### Changed
- Person detail: Relationships are now sorted by age (descending - oldest first)

## [1.0.60] - 2024-12-19

### Fixed
- Team form: Fixed `getTeam` API method to accept params (including `_embed`), ensuring logos display on team list and in work history
- Team form: Added explicit query refetching after logo upload to ensure embedded media data is refreshed

## [1.0.59] - 2024-12-19

### Fixed
- Team form: Created custom REST endpoint to set team logo using WordPress `set_post_thumbnail()` function, ensuring featured image is properly saved

## [1.0.58] - 2024-12-19

### Fixed
- Team form: Fixed logo upload payload structure - featured_media now properly saved

## [1.0.57] - 2024-12-19

### Fixed
- Team detail: Logo now properly loads and displays on team detail page

## [1.0.56] - 2024-12-19

### Added
- Team form: Logo upload functionality when editing a team
- Person detail: Team logos now displayed in work history section instead of generic icon

## [1.0.55] - 2024-12-19

### Changed
- Dates overview: Today's dates now display in green (matching dashboard reminders)
- Dates overview: Removed days-until indicators, showing only the date number

## [1.0.54] - 2024-12-19

### Added
- Favicon: Added sparkles favicon (SVG) to match the app branding

## [1.0.53] - 2024-12-19

### Changed
- Layout: Changed sidebar logo icon from Home to Sparkles

## [1.0.52] - 2024-12-19

### Changed
- Rebranded application from "Oikos" to "Koinastra"
- Centralized app name configuration in `src/constants/app.js` for easy future changes
- All app name references now use the centralized `APP_NAME` constant

## [1.0.51] - 2024-12-19

### Fixed
- Date form: Prevented form reset from clearing date type selection after user selects a value
- Date form: Added form initialization tracking to prevent unwanted resets

## [1.0.50] - 2024-12-19

### Fixed
- Date form: Date type select now properly updates when selecting a value

## [1.0.49] - 2024-12-19

### Changed
- Person detail: Important dates are now ordered by date ascending (earliest first)

## [1.0.48] - 2024-12-19

### Added
- Layout: Added home icon next to Oikos title in the sidebar

## [1.0.47] - 2024-12-19

### Changed
- Design: Switched color palette from blue to warmer amber tones throughout the application

## [1.0.46] - 2024-12-19

### Changed
- Rebranded application from "Personal CRM" to "Oikos" across all user-facing text
- Updated logo, welcome message, document titles, and email reminders

## [1.0.45] - 2024-12-19

### Added
- User menu: Shows current user's avatar with dropdown menu
- User menu: "Edit profile" link to WordPress user profile page
- User menu: "WordPress admin" link (only visible for admin users)
- Backend: New REST endpoint `/stadion/v1/user/me` to get current user information

## [1.0.44] - 2024-12-19

### Changed
- Dashboard: Upcoming reminders happening today now display in green instead of red

## [1.0.43] - 2024-12-19

### Added
- Person form: Email field when creating a new person
- Person form: Automatically fetches and sets Gravatar profile photo if email has a Gravatar
- Backend: New REST endpoint to sideload Gravatar images for people

## [1.0.42] - 2024-12-19

### Fixed
- Date form: People selector now shows all people, not just the first 100
- Date form: Uses pagination-aware usePeople hook instead of limited direct query

## [1.0.41] - 2024-12-19

### Added
- Person detail: Click on person's photo to upload/change their picture
- Person detail: Photo upload with file validation (image files only, max 5MB)
- Person detail: Loading indicator during photo upload

## [1.0.40] - 2024-12-19

### Added
- Work history: Can now set both "current job" and a future end date simultaneously
- Work history: Daily cron job automatically sets is_current=false when end_date passes

### Changed
- Work history form: End date field is no longer disabled when "current job" is checked
- Work history form: End date can be set even for current positions to schedule automatic transition

## [1.0.39] - 2024-12-19

### Fixed
- Team detail: Employees with end dates in the future are now correctly shown as current employees, not former

## [1.0.38] - 2024-12-19

### Fixed
- Person form: Now properly sets post title when creating or updating a person
- Person form: Data storage now works correctly

### Added
- Person form: Birthday field when creating a new person
- Person form: Automatically creates an important_date post for birthday when provided

## [1.0.37] - 2024-12-19

### Added
- People list: Sort controls to sort by first name or last name, ascending or descending
- People list: Default sorting is now first name ascending (changed from last name)

### Changed
- People list: Sorting now uses a dropdown selector and order toggle button

## [1.0.36] - 2024-12-19

### Changed
- Relationship form: Related Person field now uses a searchable dropdown instead of a simple select
- Relationship form: People are sorted alphabetically by first name, ascending
- Relationship form: Search works by name, first name, or last name

## [1.0.35] - 2024-12-19

### Changed
- Person detail: Work history is now sorted by start date descending (most recent first)
- Person detail: Current positions appear at the top of the work history list

## [1.0.34] - 2024-12-19

### Fixed
- Person detail: HTML entities in relationship names and labels are now properly decoded and displayed

## [1.0.33] - 2024-12-19

### Fixed
- Relationship form: Relationship type dropdown now correctly pre-selects the current relationship type when editing

## [1.0.32] - 2024-12-19

### Fixed
- Relationship form: Relationship type dropdown now shows all available types (increased limit from 10 to 100)

## [1.0.31] - 2024-12-19

### Fixed
- Person detail: Edit and Add Relationship buttons now navigate to dedicated relationship form instead of person edit form
- Person detail: Relationship form allows editing individual relationships without editing the entire person

### Added
- Person detail: New RelationshipForm component for adding and editing relationships independently

## [1.0.30] - 2024-12-19

### Added
- Person detail: Add and remove labels directly from the person detail page
- Person detail: Remove button (X) appears on hover for each label
- Person detail: Dropdown selector to add new labels from available labels

## [1.0.29] - 2024-12-19

### Changed
- Person detail: LinkedIn contact types now show LinkedIn icon instead of label text
- Person detail: LinkedIn icon styled with brand color (blue-600)

## [1.0.28] - 2024-12-19

### Changed
- Team detail: Removed person-level access control restriction - if you can view a team, you can see all its employees
- Team detail: Now checks team access instead of filtering employees by person-level access permissions

## [1.0.27] - 2024-12-19

### Fixed
- Team detail: Fixed team people query by removing unreliable meta_query with ACF repeater fields and filtering in PHP instead
- Team detail: Now properly finds people by checking work_history using ACF's get_field() function which handles repeater fields correctly

## [1.0.26] - 2024-12-19

### Fixed
- Team detail: Fixed bug where employees weren't showing due to missing admin check in access control filtering
- Team detail: Fixed type comparison issue between team IDs (string vs integer) that prevented matching work history entries

## [1.0.25] - 2024-12-19

### Changed
- Performance: Optimized team people query to apply access control filtering early, reducing query scope
- Performance: People list now batches team fetches into a single API call instead of individual queries (fixes N+1 query problem)
- Performance: Made `get_accessible_post_ids` method public in access control class for reuse in optimized queries

## [1.0.24] - 2024-12-19

### Changed
- Team detail: Reorganized employee display into two separate sections: "Current Employees" and "Former Employees"
- Team detail: Each section now has its own card for better visual separation
- Team detail: Improved empty states for both current and former employee sections

## [1.0.23] - 2024-12-19

### Changed
- People list: Now fetches all people using pagination (removed 100 person limit)
- People list: Added lazy loading for person thumbnails to improve page load performance
- Dashboard: Added lazy loading for person thumbnails in Recent People and Reminders sections
- Dates list: Added lazy loading for person thumbnails
- Team detail: Added lazy loading for employee thumbnails

## [1.0.22] - 2024-12-19

### Added
- People list: Filter functionality with favorites toggle and label multi-select
- People list: Active filter chips showing applied filters with quick remove options
- People list: Filter button shows badge count when filters are active
- People list: "No results" state when filters don't match any people

## [1.0.21] - 2024-12-19

### Removed
- Removed duplicate search box from People list page (global search in top bar is sufficient)

## [1.0.20] - 2024-12-19

### Changed
- Dashboard: Upcoming reminders now link to the related person's detail page when clicked
- Dashboard: Increased reminder photo size from 6x6 to 10x10 pixels for better visibility

## [1.0.19] - 2024-12-19

### Added
- Added WhatsApp button for mobile phone numbers in contact details (opens WhatsApp with the phone number)

## [1.0.18] - 2024-12-19

### Fixed
- Fixed tel: links for phone numbers: now properly removes Unicode marks and all non-digit characters (except + at the start)

## [1.0.17] - 2024-12-19

### Fixed
- Changed ACF repeater fields to use empty arrays `[]` instead of `null` when empty, as WordPress REST API requires arrays

## [1.0.16] - 2024-12-19

### Fixed
- Fixed error when saving contact details: ACF repeater fields (work_history, relationships) are now properly formatted as arrays or null

## [1.0.15] - 2024-12-19

### Fixed
- Person names now properly decode HTML entities (e.g., &#8211; displays as a normal dash)

## [1.0.14] - 2024-12-19

### Changed
- People list: People are now sorted alphabetically by last name (with first name as secondary sort)
- People list: Team name is now displayed below each person's name (shows current team or most recent)

## [1.0.13] - 2024-12-19

### Added
- Contact information: Website and URL type contacts (LinkedIn, Twitter, Instagram, Facebook) are now clickable links opening in a new tab
- Contact information: Address type contacts now link to Google Maps opening in a new tab

## [1.0.12] - 2024-12-19

### Fixed
- Date type dropdown now fetches all date types (increased limit from 10 to 100)

## [1.0.11] - 2024-12-19

### Changed
- Date type dropdown now properly fetches and displays all date types from the Date Types taxonomy
- Date types are sorted alphabetically for better user experience

## [1.0.10] - 2024-12-19

### Changed
- Removed "Anniversary" date type, replaced with "Wedding" date type
- Wedding date type now auto-generates title as "Wedding of <person 1> & <person 2>" format
- Updated auto-title generation logic to handle wedding dates with proper format

## [1.0.9] - 2024-12-19

### Changed
- Person detail page: Contact detail edit button now navigates to dedicated contact detail edit form instead of person edit screen
- Person detail page: "Add contact detail" button now navigates to dedicated contact detail form instead of person edit screen

### Added
- Added dedicated Contact Detail form page for adding and editing individual contact details

## [1.0.8] - 2024-12-19

### Changed
- Person detail page: Work history edit button now navigates to dedicated work history edit form instead of person edit screen
- Added dedicated Work History form page for editing individual work history items

## [1.0.7] - 2024-12-19

### Changed
- Person detail page: Work History section now always visible (even when empty)
- Person detail page: Team names now displayed instead of "View Team" link in work history
- Person detail page: Added "Add Work History" button to Work History section

### Added
- Person detail page: Added edit button for each work history item
- Person detail page: Added delete button for each work history item

## [1.0.6] - 2024-12-19

### Added
- Person detail page: Added delete button for each contact detail
- Person detail page: Added delete button for each important date
- Person detail page: Added delete button for each relationship
- Person detail page: Added delete button for each note/timeline item
- Person detail page: Added edit button for each relationship

## [1.0.5] - 2024-12-19

### Changed
- Person detail page: Show person labels underneath age in the main card
- Person detail page: Removed birthday from main card, now appears as first date in Important Dates card
- Person detail page: Contact Information card now always visible with "Add contact detail" button
- Person detail page: Email fields are now clickable mailto: links
- Person detail page: Phone numbers are now clickable tel: links (spaces and dashes removed)
- Person detail page: Added edit button for each contact field
- Person detail page: Important Dates card now always visible with "Add Important Date" button
- Person detail page: Relationships card now always visible with "Add Relationship" button

## [1.0.4] - 2024-12-19

### Fixed
- Fixed 404 errors when navigating to individual person, team, or date pages
- WordPress now properly serves index.php for all app routes, allowing React Router to handle routing
- Disabled rewrite rules for custom post types to prevent URL conflicts
- Fixed React error #310 ("Rendered more hooks than during the previous render") by removing `useParams()` from `useRouteTitle` hook
- `useRouteTitle` now extracts route IDs from pathname instead of using `useParams()`, ensuring consistent hook calls regardless of route context
- Fixed React error #310 on Person Detail pages by moving `useDocumentTitle` hook calls before early returns in all detail and form components
- All hooks are now called consistently on every render, even during loading/error states
- Fixed "Rendered more hooks than during the previous render" error by ensuring useSearch always receives a string (never null)
- Fixed minified React error caused by improper handling of empty search queries
- Added safety checks for search results to prevent property access errors
- Note: After updating, you may need to flush rewrite rules by going to Settings > Permalinks and clicking "Save Changes"

## [1.0.3] - 2024-12-19

### Fixed
- Search form now works and displays results in a dropdown
- Search form is now center-aligned in the header
- User menu placeholder is now right-aligned

## [1.0.2] - 2024-12-19

### Fixed
- Page title now updates dynamically based on current route instead of always showing "Page not found"
- Document title now shows appropriate page names (Dashboard, People, Teams, etc.) and entity names for detail pages

## [1.0.1] - 2024-12-19

### Changed
- Important Dates overview now uses masonry layout for date blocks
- Increased month heading size on Important Dates overview screen
