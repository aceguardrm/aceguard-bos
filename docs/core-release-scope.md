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
- [x] Configure the local web-server process for 10 MiB file uploads.
- [x] Operator verified upload, download/open and deletion of a 4,340.4 KB PDF.
- [x] Provide and verify the corrected Start-BOS.cmd launcher.
- [x] Provide local operation and email limitation guidance.
- [x] Implement Backup-BOS.cmd with restricted folders, database export, archive/document checks and code history.
- [x] Execute the new backup tool on the laptop and confirm successful completion.
- [ ] Verify recovery from a current laptop backup in an isolated environment.
- [ ] Retain a protected copy of the current laptop backup off the laptop.

## Local release evidence
- Planner and Reports code committed as 45e581b and pushed to GitHub.
- Operator-supplied Windows test output: 80 tests passed, 446 assertions.
- Tests include workspace isolation, guest redirects, deadline filters and report totals.
- Operator confirmed Planner and Reports pages load locally.
- Original APP_KEY retained during recovery; local login and MFA succeeded.
- Original server availability is not a prerequisite for laptop development.
- Operator confirmed the corrected launcher opens the local dashboard.
- Operator confirmed larger-than-2-MiB PDF upload/download/deletion succeeds.
- Backup-BOS.cmd succeeded on 29 December 2026: backup-20261229T000502Z-b5d42278.
- Database compression, archived configuration, one archived document and Git bundle checks passed.
- Isolated restore verification is implemented but not yet executed; an off-laptop copy is still pending.

## Historical server release evidence
Documents release: ec3650f.
Staging suite at that release: 77 tests, 410 assertions, passed.
GitHub BOS validation passed for feature commit 0c7acdd.
Production schema, administrator access and private storage read/write/delete
verification passed.
Live browser document upload/download/deletion acceptance remains pending
until explicitly confirmed by the operator.
