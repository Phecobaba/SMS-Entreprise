# Result configuration: design notes

Pages (all in docs/design/app/wave2b1/): result-configuration.html (Components step), -add-component, -grade-scale, -grade-scale-gap, -template, -comments, -empty, result-template-form, result-template-form-errors. New styles: result-config.css. These replace result-component-form.html and result-component-locked.html (delete them).

Idea: one page per Section, four steps in order: Components, Grade scale, Template, Comments. A green banner says when the Section is ready for report cards. Anything results already use is locked (lock badge with count); to change it, create a new template next term.

Assumptions for Codex to verify at Step 0 (do not build what the data cannot support):
- Each Section sets its own Subject total (100, 1500, anything). Components in a template must add up to it (live total shown; error if not). The Subject total locks once results use it. Grades always use 0 to 100: a score is converted to a percentage first.
- A grade scale must cover 0 to 100 without gaps to be selectable; gaps are shown hatched, with a hint when adding a band.
- "Copy to a new scale" is how a locked scale is changed.
- Comment modes and ranges (by average) are proposed; proprietor comment title is school-wide.
- Head sees only their own Section tab. Not drawn separately.
- Bursar has no access to this page.
Checked in a browser at 1280, 768, 390: no overflow, no tap target under 44px.
