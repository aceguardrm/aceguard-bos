# BOS core release scope

## Current delivery target
Complete and operate the application locally on Ray's Windows laptop.
Hosting recovery and public deployment are deferred.

## Available functionality
- Executive dashboard and ranked actions.
- Organisation workspaces and existing Business Pulse/security assessments.
- Projects and project tasks.
- Authenticator MFA and recovery codes for enrolled accounts.
- Workspace viewer, editor and administrator roles.
- Platform administrator access.
- Member management and email invitations.
- Workspace access history.
- Private PDF/TXT documents, up to 10 MiB each.
- Document upload/deletion for editors and administrators.
- Document listing/download for authorised workspace members.
- Knowledge Hub navigation and workspace document counts.
- Workspace-scoped Planner with task status and deadline filters.
- Workspace delivery reports with browser print / Save as PDF support.

## Planned, outside this core release
Microsoft 365 integration, Compliance, Risk Centre,
AI Executive and the Organisation settings module.
These navigation items are labelled Planned and do not act as links.

## Known limits
- Files are not scanned for malware.
- MFA is available; universal enrolment enforcement is not established.
- Access history records access changes, not all application activity.
- Audit model hooks do not prevent direct SQL modification.
- Document filesystem deletion cannot be rolled back by a database transaction.
- Workspace deletion through the application is blocked while documents remain.
- Direct SQL or bulk model deletion bypasses the controller deletion guard.
- SQLite tests do not verify MariaDB row-lock concurrency.
- Previous server backup and restore checks do not establish a current laptop backup schedule.
- Local mail uses the array mailer: invitations and password-reset emails are not delivered.
- Public hosting, monitoring and deployment are deferred.

## Laptop completion checklist
- Confirm local PHP upload limits support the advertised 10 MiB files.
- Verify local document upload/download/deletion and downloaded contents.
- Provide a repeatable local startup procedure.
- Back up the current local database, storage/app, original APP_KEY and code together.
- Verify recovery from a current laptop backup into an isolated environment.
- Document local invitation/password-reset limitations and daily use.

## Local release evidence
- Planner and Reports code committed as 45e581b and pushed to GitHub.
- Operator-supplied Windows test output: 80 tests passed, 446 assertions.
- Tests include workspace isolation, guest redirects, deadline filters and report totals.
- Operator confirmed Planner and Reports pages load locally.
- Original APP_KEY retained during recovery; local login and MFA succeeded.
- Original server availability is not a prerequisite for laptop development.

## Historical server release evidence
Documents release: ec3650f.
Staging suite at that release: 77 tests, 410 assertions, passed.
GitHub BOS validation passed for feature commit 0c7acdd.
Production schema, administrator access and private storage read/write/delete
verification passed.
Live browser document upload/download/deletion acceptance remains pending
until explicitly confirmed by the operator.
