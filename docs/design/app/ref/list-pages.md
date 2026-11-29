# Signed-in list and index pages

Inventory date: 2026-11-21. “School scale” assumes about 1,500 pupils and 120 staff. “Existing controls” lists only filters, tabs or searches implemented by the current controller/view. “Supported fields” are fields already used by that query or displayed data; they are not proposed controls.

## People, accounts and admissions

| Page | Route · controller | Roles/gate | Row and likely scale | Paging | Existing controls | Supported fields |
|---|---|---|---|---|---|---|
| Students | `students.index` `/students` · `StudentController@index` | Admin, `view_students` | One pupil; ~1,500 | 20 | Search; Section; status | Pupil name, current/historical registration number, Section, status |
| Student import | `students.imports.create` `/students/import` and `students.imports.show` `/students/import/{import}` · `StudentImportController` | Admin, `create_students` | One uploaded CSV row; configured import cap | Preview is bounded by import cap rather than paged | Upload/check, duplicate acknowledgement, class/arm resolution | CSV row number, pupil/class/arm/number/parent fields, error state |
| Parents | `parents.index` `/parents` · `ParentDirectoryController@index` | Admin/Head/Bursar with `view_parents`; section scoping unless `view_all_parents` | One parent profile; up to ~1,500+ | 20 | Search | Parent name, username, email, linked pupil name, fee status |
| Parent detail children | `parents.show` `/parents/{parent}` · `ParentDirectoryController@show` | Same as Parents | One linked child; usually 1–5, worst case bounded by family | Not paginated; acceptable family-sized relation | “Link another child” search (minimum 2 characters, max 20 results) | Pupil name, username, email, class, fee status |
| Staff HR | `staff.index` `/staff` · `StaffController@index` | Admin, `manage_staff_records` | One employment record; ~120 | 20 | None | Name, job title, status, employment/contract fields |
| Head Staff | `head.staff.index` `/head/staff` · `HeadStaffController@index` | Head, `view_section_staff` | One active staff member linked to Head Section(s); up to ~120 | 25 | Name search | Name, email, roles, Sections, teaching/form-teacher links, discipline count |
| Staff access | `staff.access.index` `/staff/access` · `StaffAccountController@index` | Admin, `manage_staff_access` | One staff user account; ~120 | 20 | None | Name, role(s), Section(s), sign-in status |
| Staff documents | `staff.show` `/staff/{staff}` · `StaffController@show` | Admin, `manage_staff_records` | One document; potentially dozens per employee | 20 | None | Document name/type/date/file |
| Staff salary history | `staff.salary` `/staff/{staff}/salary` · `StaffController@salary` | `view_staff_salary` | One salary row; typically tens per employee | 20 via `StaffRecords::salaries` | None | Amount, effective date, recorder |
| Staff discipline history | `staff.discipline` `/staff/{staff}/discipline` · `StaffController@discipline` | `view_staff_disciplinary` | One discipline row; typically tens per employee | 20 via `StaffRecords::discipline`; Head detail also pages 20 | None | Type, date, description, resolution, issuer |
| Applications | `admissions.applications.index` `/admissions/applications` · `ApplicationAdminController@index` | Admin `manage_admissions`; Head access validated by application/session Section scope | One public application; hundreds or thousands over time | 20 | Search; tabs All, Paid, Unpaid, Awaiting date, Expired | Child/guardian names, public reference, status, class/Section, payment/session state |
| Candidates | `admissions.index` `/admissions` · `AdmissionController@index` | Admin, `manage_admissions` | One converted candidate; up to annual applicant volume | 20 | None | Candidate/user, applied class/Section, status, exam submissions |
| Admission checklist items | same Candidates page · `AdmissionController@index` | Admin, `manage_admissions` | One configured checklist item; small school-defined list | 20 (`items_page`) | None | Label |
| Exam sessions | `admissions.sessions.index` `/admissions/exam-sessions` · `ExamSessionController@index` | Admin/Head, `manage_exam_sessions`, Section-scoped | One session; usually tens/year | 20 | None | Name, date/time, Section, venue/in-person flag, application count |
| Session account candidates | `admissions.sessions.edit` `/admissions/exam-sessions/{session}/edit` · `ExamSessionController@edit` | Admin/Head, `manage_exam_sessions` (account creation further Admin-only in controller) | One candidate assigned to session; worst case an entire sitting (~1,500) | Not paginated (`get()`); watch at very large sittings | Selection for account creation/reset | Candidate name/account state |
| Incoming from Primary | `academics.promotion.incoming.index` `/academics/promotion/incoming` · `IncomingAdmissionController@index` | Admin/Head, `manage_promotions`, destination Section-scoped | One awaiting pupil; up to a graduating cohort (~100–300) | 20 | Section (Admin), selection/action | Pupil, source arm/date, destination class/arm suggestions |
| Promotion roster | `academics.promotion.index` `/academics/promotion` · `PromotionController@index` | Admin/Head, `manage_promotions`, Section-scoped | One active pupil in selected source class/arm; typically 20–100 | 20 through `StudentDirectory::activeForArms` | Section, source class, source arm | Pupil, source class/arm, destination choice/status |

## Payments and fees

| Page | Route · controller | Roles/gate | Row and likely scale | Paging | Existing controls | Supported fields |
|---|---|---|---|---|---|---|
| Payments overview — invoices | `payments.index` `/payments` · `PaymentController@index` | Admin/Bursar, `manage_payments` | One invoice; 4,500+ for three terms, plus one-offs | 20 (`invoices_page`) | Independent page number | Invoice number, pupil/applicant, type, amount, status, term/date |
| Payments overview — payments | same page | Admin/Bursar | One confirmed payment; thousands/year | 20 (`payments_page`) | Independent page number | Invoice, amount, method, reference, paid date |
| Payments overview — expenses | same page | Admin/Bursar | One expense; hundreds/year | 20 (`expenses_page`) | Independent page number | Payee/description, amount, date |
| Payments overview — application payments | same page | Admin/Bursar | One application attempt; applicant volume | 20 (`application_payments_page`) | Independent page number | Applicant/application, reference, status, amount/date |
| Record payment | `payments.record.index` `/payments/record` · `PaymentController@record` | Admin/Bursar, `manage_payments` | One eligible unpaid invoice; up to thousands | 20 | Search | Pupil/applicant name, username, current/historical registration number; invoice kind/status |
| Awaiting approval | `payments.approvals.index` `/payments/approvals` · `PaymentController@approvals` | Admin/Bursar, `manage_payments`; approval actions need `approve_payments` | One awaiting manual submission; operational queue | 20 | None | Payer/invoice, teller/reference, amount/method, submitted date |
| Recently rejected manual submissions | same page | Admin/Bursar | One rejected submission | Last 10 only | None | Decision date/reason, invoice/payer |
| Receipts | `payments.receipts.index` `/payments/receipts` · `ReceiptController@index` | Admin/Bursar, `manage_payments` | One issued receipt; one per confirmed payment, thousands/year | 20 | None | Receipt number, date, payer, child/applicant, amount, method |
| Fee items | `fees.schedule.index` `/fees/schedule` · `FeeInvoicingController@schedule` | Admin/Bursar, `manage_fee_schedule` | One fee item; usually tens | 20 (`items_page`) | Term selection shared by page | Name and usage count |
| Fee schedule lines | same page | Admin/Bursar | One item/scope price line per term; tens to hundreds | 20 (`lines_page`) | Term selection | Term, item, Level/class/department scope, amount |
| Generate invoices preview | `fees.generate.index` `/fees/generate` · `FeeInvoicingController@generate` | Admin/Bursar, `manage_fee_schedule` | Preview/count workflow rather than persistent row list | Not a growing list | Term, Section, Level | Term/Section/Level and eligible/skipped counts |
| Not invoiced | `fees.not-invoiced.index` `/fees/not-invoiced` · `FeeInvoicingController@notInvoiced` | Admin/Bursar, `manage_fee_schedule` | One active pupil lacking a term invoice; up to ~1,500 | 20 | Term | Pupil, class, term and skip reason/context |
| Student/Parent fees | `payments.mine.index` `/my-fees` · `PortalPageController@fees` | Current Student or linked Parent, ownership/payment gate | One invoice; typically tens across school years | 20 via `PaymentLedger::portalInvoices` | Parent child selector in shared portal context | Invoice kind, term, amount/balance/status, parts, receipts |
| Applicant payments | application status page (public ownership, not signed-in menu) | Signed/cookie applicant access | One application invoice/attempt | 20 in ledger when listed | None | Attempt status/reference/date/amount |

## Results, attendance and classwork

| Page | Route · controller | Roles/gate | Row and likely scale | Paging | Existing controls | Supported fields |
|---|---|---|---|---|---|---|
| Results workspace — results | `results.index` `/results` · `ResultWorkflowController@index` | Teacher/Admin/Head, `view_results_workspace`, scoped by assignment/Section | One subject result; up to pupils × subjects × terms | 20 | Workspace (`teaching`/`review`), teaching pair and review context supplied by page | Status, pupil, subject, arm/class, term, updated date |
| Results workspace — report cards | same page | Admin/Head/form teacher according to card scope | One compiled pupil card | 20 (`cards_page`) | Workspace context | Pupil, arm/class, term, card status/compiled date |
| Teaching pair class list | `results.teacher.pair` `/results/teaching/{class}/{subject}` · `ResultWorkflowController@teacherPair` | Assigned Teacher/Admin with `enter_results` | One active pupil in the class; usually 20–100 | 20 | Pair comes from URL; page states/tabs for score progress | Pupil, arm, result status/scores/rejection reason |
| My class report cards | `results.teacher.class` `/results/my-class/{arm}` · `ResultWorkflowController@teacherClass` | Exact form teacher/Admin as authorized | One report card/pupil for arm | 20 | Arm from URL | Pupil, term/card status/compiled date |
| Result configuration — components | `results.configuration` `/results/configuration` · `ResultConfigurationController@index` | Admin/Head with resolved result-configuration permission | One component; small configuration list | 15 (`components_page`) | Section selection | Section, name, maximum, usage/lock state |
| Result configuration — grade scales | same page | Same | One scale; small configuration list | 15 (`schemes_page`) | Section selection | Section, bands/coverage, completeness, usage/lock state |
| Result configuration — active templates | same page | Same | One active template scope; small configuration list | 15 (`templates_page`) | Section selection | Scope, scale, components, result count/lock state |
| Result configuration — retired templates | same page | Same | One retired template | 15 (`retired_templates_page`) | Section selection/collapsed state | Scope, retire date/actor, result count |
| Grade bands and comment ranges | same page | Same | Bands/ranges within selected Section; normally dozens | Loaded as bounded configuration collections, not paginated | Section/scale/comment type context | Bounds, grade/remark; comment type and average bounds |
| Student/Parent report cards | `results.mine.index` `/my-results` · `PortalPageController@results` | Current Student or linked Parent; ownership and payment gating | One compiled card per term; tens | 20 | Parent child selector | Term, class, compiled/released state |
| Attendance arms | `attendance.index` `/attendance` · `AttendanceController@index` | Form teacher, Admin/Head according to `mark_attendance`/`manage_attendance` | One class arm available to actor; at most school arm count (~60–120) | Not paginated; bounded by school structure | None | Class/arm, pupil count, form teacher assignment |
| Attendance roll | `attendance.day` `/attendance/arms/{arm}` · `AttendanceController@day` | Exact form teacher or authorized manager | One active pupil in arm; usually 20–50 | Not paginated; a single class roll | Date and Morning/Afternoon session | Pupil and session status; lock/not-held state |
| Attendance alerts | `attendance.alerts` `/attendance/alerts` · `AttendanceController@alerts` | Admin/Head, `view_attendance_alerts`, Section-scoped | One open alert per arm/date/session; potentially hundreds | 20 via `AttendanceService::alerts` | Page links/actions; no query filter | Date, session, arm/Section, resolution/not-held preview |
| Sessions not held | `attendance.settings` `/attendance/settings` · `AttendanceController@settings` | Admin/Head, `manage_attendance` | One not-held date/session entry; grows over years | 20 | Section; preview date/session | Section, date, session, marker |
| Student/Parent attendance | `attendance.mine` `/my-attendance` · `PortalPageController@attendance` | Current Student or linked Parent; payment gate | One recorded school day, fixed latest 30 | Fixed cap 30 | Parent child selector | Date, Morning/Afternoon status and percentage summary |
| Staff assignments | `assignments.index` `/assignments` · `AssignmentController@index` | Teacher/Admin, `mark_assignments`, scoped to assigned pairs | One assignment; grows each term | 20 via `AssignmentService::staffList` | Assigned pair context in create form | Pair, arm, title, due date, submission counts |
| Assignment submissions | `assignments.show` `/assignments/{assignment}` · `AssignmentController@show` | Authorized assignment teacher/manager | One pupil in assignment class | Not paginated; a single class roster | None | Pupil and submission status |
| Student/Parent assignments | `assignments.mine` or `assignments.parent` | Current Student/linked Parent | One assignment submission; hundreds over years | 20 | Tabs/filter `todo`, `done`, `all`; parent child selector | Status, subject, title, due date |
| Staff E-Notes | `enotes.index` `/enotes` · `ENoteController@index` | Teacher/Admin, `upload_enotes`, scoped to assigned pairs | One note; grows by term/year | 20 | Assigned Subject · Class pair | Class, subject, title, file/link, date |
| Student E-Notes | `enotes.mine` `/my-enotes` · `PortalPageController@enotes` | Active Student | One note for class | 20 | Subject | Subject, title, file/link, date |

## CBT

| Page | Route · controller | Roles/gate | Row and likely scale | Paging | Existing controls | Supported fields |
|---|---|---|---|---|---|---|
| CBT exams | `cbt.staff.index` `/cbt` · `ExamStaffController@index` | Admin/Head, `manage_cbt`, pair/Section scoped | One exam; tens to hundreds/year | 20 | Standard vs entrance route context | Type, Subject · Class, schedule, status, creator/Section |
| Entrance exams | `cbt.staff.entrance` `/cbt/entrance-exams` · same controller | Admin/Head, `manage_cbt` | One exam with pass mark | 20 | Route forces entrance subset | Linked class(es), schedule, pass mark, status |
| Exam types | `cbt.staff.types.index` `/cbt/types` · `ExamStaffController@types` | Admin/Head, `manage_cbt` | One exam type; small structural list | Hard cap 100, not paginated | None | Name, active state, exam count |
| Exam questions | `cbt.staff.show` `/cbt/exams/{exam}` · `ExamStaffController@show` | Authorized Admin/Head | One question; exam-sized (typically tens/hundreds) | Shown as the exam's question collection, not paginated | Setup/bulk-upload state | Position, prompt, type, mark, options/correct answers |
| Bulk question preview | POST preview rendered on exam page | Authorized Admin/Head | One CSV question row; upload-sized | Import preview cap/workflow, not paginated | Error/clean preview and apply/cancel | Row/column, prompt/type/options/answers/mark/error |
| Exam attempts | `cbt.staff.attempts` `/cbt/exams/{exam}/attempts` · `ExamStaffController@attempts` | Authorized Admin/Head | One pupil/candidate attempt; up to ~1,500 | 20 | None | Participant, attempt number, status, start/submit times, score |
| Live progress | `cbt.staff.progress` `/cbt/exams/{exam}/progress` · `ExamStaffController@progress` | Authorized Admin/Head | One eligible/started participant; up to ~1,500 | Current progress payload, not paginated | Refresh | Participant, state, time/answers/progress |
| Resit grants | exam detail/progress context | Authorized Admin/Head | One individual grant; bounded by exam participants | Not a separate index | Grant/withdraw actions | Pupil, attempt/grant state, actor/date |
| CBT results exams | `cbt.results.index` `/cbt-results` · `CbtResultsController@index` | Teacher/Admin/Head, `view_cbt_results`, pair/Section scoped | One exam with submitted count | 20 | None | Subject · Class/type, schedule/status, submitted count |
| CBT result attempts | `cbt.results.show` `/cbt-results/{exam}` · `CbtResultsController@show` | Authorized viewer | Latest submitted attempt per pupil/candidate | 20 | None | Participant, attempt, score, submitted time |
| CBT pupil attempt history | `cbt.results.pupil` `/cbt-results/{exam}/pupils/{submission}` · `CbtResultsController@pupil` | Authorized viewer | One attempt for selected participant; normally few | Not paginated; participant-sized history | None | Attempt number, answers, score, time |
| My Exams | `cbt.mine` `/my-exams` · `ExamParticipantController@index` | Student/Candidate ownership | One eligible exam; usually tens | 20 via `ExamWorkflow` | Availability/state grouping in page | Schedule/window, status, attempts/result release |

## Academics, administration and notifications

| Page | Route · controller | Roles/gate | Row and likely scale | Paging | Existing controls | Supported fields |
|---|---|---|---|---|---|---|
| Sections | `academics.index` `/academics` · `AcademicStructureController@sections` | Admin, `manage_academics` | One Section; fixed small list | Cap 100 | None | Name, head, Level/class counts |
| Departments | `academics.departments.index` `/academics/departments` · same controller | Admin | One department; small structural list | 20 | None | Name, class count |
| Levels | `academics.levels.index` `/academics/levels` · `AcademicConfigurationController@levels` | Admin/Head, permission checked in controller | One Level; small structural list | Cap 100 | Section | Name, Section, reference counts |
| Classes | `academics.classes.index` `/academics/classes` · `AcademicStructureController@classes` | Admin/Head, Section-scoped | One class (arms nested); tens | 20 | Section, Level, department | Name, Level/Section, department, position, arm/student counts |
| Sessions and terms | `academics.sessions.index` `/academics/sessions` · `AcademicConfigurationController@sessions` | Admin, `manage_academics` | One session/term; fixed historical configuration | Cap 100 each | None | Names, dates, current/usage counts |
| Subjects | `academics.setup` `/academics/setup` · `AcademicConfigurationController@index` | Admin/Head, Section-scoped | One subject | 15 (`subjects_page`) | Section | Name, Section, reference counts |
| Class-subject assignments | same page | Admin/Head | One class-subject pair | 15 (`assignments_page`) | Section | Class, Subject · Class, Section |
| Bulk subject wizard | `academics.bulk-subjects.index` | Admin/Head | Level/classes/subjects are school-structure choices | Bounded option collections | Wizard step, Level, department, classes, subjects | Existing Level/department/class/subject relations |
| Teacher assignments | `academics.teacher-assignments.index` | Admin/Head | One class-subject assignment cell/teacher relation; potentially classes × subjects | Matrix/structured page, not paginator | Mode by teacher or class; Section and relevant choices | Teacher, class, subject, existing assignment, result count warning |
| Activity log | `activity-log.index` `/activity-log` · `ActivityLogController` | Admin, `view_activity_log` | One audit event; very large over time | 25 | From date, to date, module, person | Action/module, actor snapshot/live actor, subject, date, metadata summary |
| Notifications | `notifications.index` `/notifications` · `NotificationController@index` | Every authenticated user | One in-app notification; grows over time | 20 | Mark one/all read | Title/message, link, read state, date; result-attention block is separate |
| Registration number history/settings | `registration-numbers.edit` `/registration-numbers` · `RegistrationNumberController@edit` | Admin, `manage_registration_numbers` | Settings plus issued-history/codes; Sections/Levels are structural | Section/Level options capped at 100 | Format parts/codes/counter/movement policy | Prefix/code, format flags, next number, lock, issued numbers/history |
| Role picker | Create staff / Staff access forms | Admin, corresponding account permissions | One base role; six default roles plus any school additions | Not paginated; fixed small picker | None | Role name and assignability authority |
| Permission display | Staff access/detail | Admin | Permissions through selected role, not an independent directory | Not paginated; role-sized | None | Permission names inherited by role |

## Unbounded or capped collections worth remembering

- `ExamSessionController@edit` loads all candidate accounts in one session with `get()`; this is the main growing list without paging.
- A single attendance roll, assignment submission roster, CBT question set, live-progress set and teacher-assignment matrix are deliberately whole-context pages. Their upper bounds are respectively one arm, one arm, one exam, one exam cohort and school class-subject pairs.
- Sections, Levels, sessions, terms, exam types, class/subject option lists and similar structural choices use explicit 100/500 caps or naturally small school-structure collections.
- The Student/Parent dashboard summaries use small fixed limits; they are not list/index pages and are not included above.

## Source anchors

- Authenticated route inventory: `routes/web.php:76-462`.
- Students and parent picker: `StudentController.php:25-61`; `ParentDirectory.php:24-48`, `:68-106`.
- Applications, Candidates and sessions: `ApplicationAdminController.php:23-41`; `AdmissionController.php:64-73`; `ExamSessionController.php:18-57`.
- Payments and fees: `PaymentController.php:29-37`, `:119-175`; `FeeInvoicingController.php:26-42`, `:138-147`; `ReceiptController.php:21-25`.
- Results and cards: `ResultWorkflowController.php:27-61`; `ResultConfigurationController.php:68-86`; `TeacherResultsWorkspace.php:87-130`, `:198`; `ResultCards.php:271-275`.
- CBT: `ExamStaffController.php:30-49`, `:202-207`; `CbtResultsController.php:17-50`; `ExamWorkflow.php:531-575`.
- Attendance and classwork: `AttendanceController.php:21-53`, `:88-135`; `AttendanceService.php:334-353`, `:474-500`; `AssignmentService.php:112-170`; `ENoteService.php:46-92`.
- Staff/account/activity lists: `StaffController.php:27-66`; `StaffRecords.php:40-53`; `HeadStaffScope.php:20-32`; `StaffAccountController.php:52-56`; `ActivityLogController.php:25-38`.
