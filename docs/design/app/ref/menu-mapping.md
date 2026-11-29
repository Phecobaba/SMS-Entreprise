# Admin menu mapping

This maps every current Admin navigation item to the design agent's proposed groups without renaming any label. It is a mapping only; the current application still renders the assembled Admin items under one **Admin** heading.

## Recommended mapping of real items

| Design group | Current real items, in recommended order | Notes |
|---|---|---|
| Academics | Academics; Bulk subjects; Teacher assignments; Promotion | Direct match to the design. Academics remains the overview for Sections and links onward to Classes, Levels, Subjects, sessions/terms, departments and arrangement screens. |
| Results and exams | Results; Result configuration; CBT; CBT results | Direct match. Results routes to the review workspace for Admin. |
| Classwork | Assignments; E-Notes | Both currently originate in the `Daily ops` source group. |
| Attendance | Attendance; Alerts | Both currently originate in `Daily ops`. Sessions & times (`attendance.settings`) remains a contextual link rather than a top-level item. |
| Admissions | Admissions | Keep the existing parent disclosure and its children: Applications, Exam sessions, Admission settings, Candidates, Entrance exams. The shell-generated Overview link points to the same URL as Applications. |
| People | Students; Parents; Staff HR; Create staff account; Staff access | Students and Parents currently originate in `Daily ops`; the staff items originate in `Administration`. |
| Fees | Payments; Record payment; Awaiting approval; Receipts; Fee schedule; Generate invoices; Not invoiced; Payment gateway | Keep Payments as a parent disclosure. See the distinction between design items and real children below. |
| School setup | School Profile; Website settings; Registration numbers; Sign-in rules; Activity log | All currently originate in `Administration`. |
| Global utilities (outside groups) | Dashboard; Notifications; Account; Sign out | Dashboard and Notifications are navigation items. Account and Sign out are shell-footer/More controls. |

## Real items for which the design has no named place

| Real label | Route | Proposed placement | Why it is currently unplaced |
|---|---|---|---|
| Record payment | `payments.record.index` (`/payments/record`) | Fees, as a child of Payments | The design names only Payments, Invoices and Receipts. |
| Awaiting approval | `payments.approvals.index` (`/payments/approvals`) | Fees, as a child of Payments | Manual-payment approval queue is absent from the design list. |
| Fee schedule | `fees.schedule.index` (`/fees/schedule`) | Fees, as a child of Payments | This is the missing fee/settings function noted from the screenshot-derived menu. |
| Generate invoices | `fees.generate.index` (`/fees/generate`) | Fees, as a child of Payments | Operational fee action absent from the design list. |
| Not invoiced | `fees.not-invoiced.index` (`/fees/not-invoiced`) | Fees, as a child of Payments | Exception queue absent from the design list. |
| Payment gateway | `payments.gateway.show` (`/payments/gateway`) | Fees, as a child of Payments | This is the actual Payment settings page for Paystack credentials, callback/webhook URLs and connection testing. |
| Notifications | `notifications.index` (`/notifications`) | Global utility | The design groups omit the notification inbox, though the header bell also reaches it. |
| Account | `account.show` (`/account`) | Global utility | Rendered by the shell footer/More, not `AppNavigation` for staff. |
| Sign out | `logout` (POST `/logout`) | Global utility | Shell action, not a page group. |

`Payments` itself already serves an invoice list, payment list, expenses list and application-payment list. `Receipts` is both a declared child of Payments and a design item.

## Design items that do not exist as matching menu items

| Design label | Current state |
|---|---|
| Invoices | There is no `Invoices` navigation label and no invoice-index route. Invoices are the first paginated list on `payments.index` (`/payments`); individual invoices use `payments.invoices.show` (`/payments/invoices/{invoice}`). |

All other named design items have a current page/route, although **Admissions** is one disclosure rather than five independent top-level rows.

## Current placement differences

The source definitions in `AppNavigation` say Academics, Teaching, Daily ops and Administration, but the multi-role assembly replaces all of those for a normal Admin with **Admin**. Consequently every semantic group in the design is currently collapsed. If the source groups were preserved, these differences would still remain:

| Item(s) | Current source group | Design group |
|---|---|---|
| Results, Result configuration, CBT, CBT results | Teaching | Results and exams |
| Assignments, E-Notes | Daily ops | Classwork |
| Attendance, Alerts | Daily ops | Attendance |
| Admissions | Daily ops | Admissions |
| Students, Parents | Daily ops | People |
| Payments and all payment children | Administration | Fees |
| Staff HR, Create staff account, Staff access | Administration | People |
| Sign-in rules, Activity log, Registration numbers, School Profile, Website settings | Administration | School setup |

## Structural observations

- **Duplicate Overview/Application destination:** Admissions renders an Overview child and an Applications child; both point to `/admissions/applications`. Payments also gets an Overview child, but it is distinct from its declared children.
- **Permission-filtered children:** a parent disclosure is shown only when the parent permission passes; each child is independently filtered by its own permission. Payment gateway therefore disappears for an Admin lacking `manage_payment_gateway`, while the rest of Payments may remain.
- **Combined-role duplicates:** Admin–Teacher users get Teaching first and Admin second. Results, CBT results, Attendance, Assignments and E-Notes can therefore appear twice. The fixed phone tab selects the first matching label, which makes its Results tab point to the teaching workspace rather than Admin review.
- **Bursar Payment gateway gate differs from Admin:** the Bursar definition displays Payment gateway under `manage_payments`; the page itself supplies the locked state because changing it is Admin-only. The Admin definition filters the link by `manage_payment_gateway`.
- **No standalone Invoices index:** the design's Invoices label cannot map one-to-one without either pointing to the Payments overview or adding a route; this inventory proposes neither change.

## Source anchors

- Admin definitions and declared children: `app/Modules/Core/Services/AppNavigation.php:123-165`.
- Role-group replacement that collapses the current Admin heading: `app/Modules/Core/Services/AppNavigation.php:56-80`.
- Permission-filtered parents and children: `app/Modules/Core/Services/AppNavigation.php:323-336`.
- Shell-generated Overview and nested More behavior: `resources/views/core/_shell-start.blade.php:49-54`; `resources/views/core/_shell-end.blade.php:17-28`.
