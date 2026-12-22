# Requirements Traceability Matrix

| Req | Implementation (main files) | Tests | Status |
|---|---|---|---|
| FR-01 | `PublicSiteController`, `resources/views/public/*` | PageRenderTest, SecurityTest t065 | Done |
| FR-02 | `Auth/*Controller`, `Services/Auth/AccountService` | AuthenticationTest | Done |
| FR-03 | `RolesAndPermissionsSeeder`, `Middleware/*`, `Services/Auth/MfaService`, `ReauthController` | AuthenticationTest, SecurityTest t052–t053, t060 | Done |
| FR-04 | `Admin/SettingsController`, `Support/PolicyDefaults`, `Tournament::setting()` | PageRenderTest, OperationsTest | Done |
| FR-05 | `Admin/SchoolController` (bulk, CSV, inline), `SchoolRequest` | TeamAndPaymentTest | Done |
| FR-06 | `Services/Registration/TeamRegistrationService`, `WindowService` | TeamAndPaymentTest, t041 | Done |
| FR-07 | `PaymentService`, `RefundService`, `Admin/PaymentReviewController`, `RefundController` | t036–t039, OperationsTest | Done |
| FR-08 | `PlayerRegistrationService`, `Services/Normalizers/*`, `Services/Uploads/*` | NormalizerTest t014–t020, PlayerRegistrationTest t021–t035 | Done |
| FR-09 | `EligibilityService` | t001–t008 | Done |
| FR-10 | `EligibilityService`, `PlayerRegistrationService` (GUARDIAN_CONSENT) | OperationsTest (guardian under 17) | Done |
| FR-11 | active-key unique columns, `PlayerRegistrationService` | t011–t013, t031–t035 | Done |
| FR-12 | `SquadService`, `Admin/SquadReviewController` | SquadWorkflowTest t009–t010, t042 | Done |
| FR-13 | `Accreditation/CardService`, `QrCredentialService`, `ExpireCredentials` | AccreditationTest t043–t045 | Done |
| FR-14 | `CheckinService`, `MarshalController`, `Admin/CheckinAdminController`, `resources/js/scanner.js` | t046–t051 | Done (real-device test pending) |
| FR-15 | `GroupService`, `FixtureService`, `Admin/CompetitionController` | CompetitionTest t071 | Done |
| FR-16 | `MatchService`, `CaptainMatchController`, `MarshalController`, `Admin/MatchAdminController` | CompetitionTest t073 | Done |
| FR-17 | `StandingsService` | t072 | Done |
| FR-18 | `MatchService::generateKnockoutFromGroups/NextRound` | CompetitionTest (knockout_generation_penalties_and_progression) | Done (standard formats) |
| FR-19 | `DisciplineService`, `Admin/DisciplineController` | t051, CompetitionTest | Done |
| FR-20 | `Admin/AnnouncementController` | OperationsTest, PageRenderTest | Done |
| FR-21 | `Reports/ReportService`, `PdfRenderer`, `FormulaGuard` | t074 | Done |
| FR-22 | `PlayerReviewController` reveal, `DataRequestController`, `Admin/PrivacyController`, `Privacy/RetentionService` | OperationsTest | Done |
| FR-23 | `Privacy/BackupService`, `BackupCommand`, `RestoreCommand`, `Admin/BackupController` | t075 | Done |
| FR-24 | `Services/Vault/*`, `Services/Integration/*`, `Admin/IntegrationController` | IntegrationSyncTest t061–t063 | Done (real Google pending) |
| FR-25 | `AuditLogger`, `security_events` | SecurityTest | Done |
| FR-26 | `public/manifest.webmanifest`, `public/sw.js`, `offline.html` | manual + PageRenderTest | Done |
| NFR-01 | `SecurityHeaders`, policies, throttles, upload inspectors | SecurityTest t052–t060 | Done |
| NFR-02 | `Crypto/*`, `PrivateDataStore`, `DocumentVault` | CryptoTest, t064–t065 | Done |
| NFR-03 | Tailwind layouts | T070 browser check (14 widths) | Done |
| NFR-04 | `lang/en`, `lang/ms` | t066–t067 | Done |
| NFR-05 | outbox, backups, contingency plan | t061–t063, t075 | Done |
| NFR-06 | — | not load-tested | Open |
| NFR-07 | layered design, docs | 137 tests | Done |
| NFR-08 | free tiers only | — | Done |
