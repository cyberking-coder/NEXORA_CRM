# External approvals and prerequisites

Every account, verification and review NEXORA depends on (D-033). Update the status when
anything changes. Owner = who must act.

| # | Item | Owner | Needed by | Submitted | Status | Blocker / notes |
| --- | --- | --- | --- | --- | --- | --- |
| 1 | Domain nexora.in with DNS access (app, api, staging, api.staging) | Owner | Phase 2 (staging), Phase 3 (live) | — | Not started | Needed for Sanctum cookies (D-031) |
| 2 | Public website on nexora.in: Privacy Policy, Terms, Data Deletion page, support email | Owner | Phase 3 (Meta review) | — | Not started | Meta and WhatsApp reviews require these URLs |
| 3 | Business documents: GST certificate or Udyam, PAN, address proof | Owner | Phase 3 | — | Not started | Used for Meta Business Verification and Razorpay KYC |
| 4 | Meta Business Verification | Owner | Phase 3 | — | Not started | Typically days to weeks |
| 5 | Razorpay account and KYC (test mode is free) | Owner | Phase 5 | — | Not started | Live mode needs KYC |
| 6 | Meta developer app; App Review for `leads_retrieval`, `pages_manage_metadata`, `pages_show_list`, `pages_read_engagement`, `business_management` | Build team, with owner as admin | Phase 3 submit, Phase 7 use | — | Not started | Needs staging screen recordings |
| 7 | WhatsApp: WATI account (first adapter, D-034) | Owner | Phase 7 | — | Not started | No Meta review needed to send |
| 8 | WhatsApp Cloud API: number, display name, message templates | Owner + build team | Phase 7 | — | Not started | Templates reviewed by Meta |
| 9 | Zoom General OAuth app (development mode); Marketplace review later | Build team | Phase 3 create, Phase 8 use | — | Not started | Pilot tenants can use Server-to-Server OAuth meanwhile |
| 10 | Amazon SES (ap-south-1): domain verification, production access | Owner | Phase 7 | — | Not started | Sandbox until AWS approves |
| 11 | Backend hosting (Mumbai): API, workers, managed MySQL 8.4 with PITR, Redis, S3 | Owner (paid, rule 6) | Phase 2 (staging) | — | Not started | Choose provider; see RUNBOOK §2 |
| 12 | Sentry project (free tier to start) | Owner | Phase 2 | — | Not started | Gives `SENTRY_LARAVEL_DSN` |
| 13 | AI provider API key | Owner | Phase 9 | — | Not started | Feature-flagged |
