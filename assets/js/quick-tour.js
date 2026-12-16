/**
 * BSE-SPMS — Interactive Spotlight Quick Tour (Dean & Professor)
 *
 * - Keeps the entire page layout strictly in place (zero horizontal shifting/overlap)
 * - Smooth in-place clamped optical zoom into each highlighted section
 * - Walks individually through every permitted sidebar navigation component
 * - Provides dedicated page-specific Quick Tours on EVERY sidebar page
 * - 4-panel blurred & dimmed backdrop + curved SVG motion trail + ghost frames
 * - Staggered Welcome entrance/exit transitions & Quick Tour Recap / Thank-You screen
 * - Fully responsive across desktop, tablet, and mobile (auto-opens mobile sidebar drawer)
 */
(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        const body = document.body;
        const role = body.getAttribute('data-tour-role') || '';
        const userId = body.getAttribute('data-tour-user-id') || '0';
        const currentPage = body.getAttribute('data-tour-page') || '';
        const dashboardUrl = body.getAttribute('data-tour-dashboard-url') || '';

        if (role !== 'dean' && role !== 'instructor') return;

        const STORAGE_KEY = `ams_quick_tour_seen_v1_${role}_${userId}`;
        const REDUCED_MOTION = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const sidebarEl = document.getElementById('sidebar');
        const sidebarOverlayEl = document.getElementById('sidebarOverlay');
        const topbarEl = document.querySelector('.topbar');

        function isMobileLayout() {
            return window.innerWidth < 992;
        }

        function getSidebarStepsForRole() {
            if (role === 'dean') {
                return [
                    {
                        selector: '[data-tour-id="sidebar-dean-dashboard"]',
                        title: 'Sidebar: Dashboard',
                        recap: 'Return to institutional KPIs, campus pass rates, and active class summaries.',
                        text: 'Dashboard gives you an institutional overview of student totals, active faculty, campus pass rates, and class offerings.',
                        preferredPlacement: 'right',
                        isSidebarItem: true
                    },
                    {
                        selector: '[data-tour-id="sidebar-dean-students"]',
                        title: 'Sidebar: Students',
                        recap: 'Browse registered students, filter by year & section, and check enrollment load.',
                        text: 'Students opens the full student directory where you can search by name, student number, or email and filter by year & section.',
                        preferredPlacement: 'right',
                        isSidebarItem: true
                    },
                    {
                        selector: '[data-tour-id="sidebar-dean-subjects"]',
                        title: 'Sidebar: Subjects',
                        recap: 'Click any subject to see all assigned professors and enrolled students.',
                        text: 'Subjects displays the curriculum catalog — click any subject row to inspect all assigned professors and enrolled students.',
                        preferredPlacement: 'right',
                        isSidebarItem: true
                    },
                    {
                        selector: '[data-tour-id="sidebar-dean-classes"]',
                        title: 'Sidebar: Classes',
                        recap: 'Audit class sections, teaching load, sessions, and 100% grading readiness.',
                        text: 'Classes shows every scheduled section, instructor assignment, session count, and grading weight setup readiness.',
                        preferredPlacement: 'right',
                        isSidebarItem: true
                    },
                    {
                        selector: '[data-tour-id="sidebar-dean-instructors"]',
                        title: 'Sidebar: Faculty',
                        recap: 'Review professor workload, inspect records, and create or manage faculty accounts.',
                        text: 'Faculty lets you inspect instructor workload, open read-only professor records, and add or manage professor accounts.',
                        preferredPlacement: 'right',
                        isSidebarItem: true
                    },
                    {
                        selector: '[data-tour-id="sidebar-dean-attendance"]',
                        title: 'Sidebar: Attendance Logs',
                        recap: 'Monitor institution-wide attendance compliance, rates, and session dates.',
                        text: 'Attendance Logs provides cross-departmental attendance metrics with class, status, and session-date filtering plus full-screen view.',
                        preferredPlacement: 'right',
                        isSidebarItem: true
                    },
                    {
                        selector: '[data-tour-id="sidebar-dean-grades"]',
                        title: 'Sidebar: Gradebook Audit',
                        recap: 'Audit component scores, college grades, and Pass/Fail standings.',
                        text: 'Gradebook Audit lets you inspect component scores, WMSU college grades, and Pass/Fail standings across every class.',
                        preferredPlacement: 'right',
                        isSidebarItem: true
                    },
                    {
                        selector: '[data-tour-id="sidebar-dean-administrators"]',
                        title: 'Sidebar: System Administrator',
                        recap: 'Create admins via the 4-step wizard with checkbox RBAC or Full Access.',
                        text: 'System Administrator lets you create admin accounts through a 4-step wizard, assign granular RBAC permissions or Full Access, and review audit trails.',
                        preferredPlacement: 'right',
                        isSidebarItem: true
                    }
                ];
            }

            return [
                {
                    selector: '[data-tour-id="sidebar-inst-dashboard"]',
                    title: 'Sidebar: Dashboard',
                    recap: 'Return to your teaching overview, today\'s sessions, and pending grades.',
                    text: 'Dashboard shows your assigned classes, enrolled student count, sessions scheduled today, and unfinalized grade totals.',
                    preferredPlacement: 'right',
                    isSidebarItem: true
                },
                {
                    selector: '[data-tour-id="sidebar-inst-classes"]',
                    title: 'Sidebar: My Classes',
                    recap: 'View assigned course sections with shortcuts to rosters, attendance, and grades.',
                    text: 'My Classes lists every course section assigned to you with grading setup status and quick links to rosters, attendance, and scores.',
                    preferredPlacement: 'right',
                    isSidebarItem: true
                },
                {
                    selector: '[data-tour-id="sidebar-inst-students"]',
                    title: 'Sidebar: Class Rosters',
                    recap: 'Enroll single or multiple students at once, filter rosters, or export CSV.',
                    text: 'Class Rosters lets you view enrolled students in full screen, add one or multiple students at once, import spreadsheets, or export CSV.',
                    preferredPlacement: 'right',
                    isSidebarItem: true
                },
                {
                    selector: '[data-tour-id="sidebar-inst-sessions"]',
                    title: 'Sidebar: Class Sessions',
                    recap: 'Schedule new meeting sessions with date/time validation and view history.',
                    text: 'Class Sessions lets you schedule new class meetings via a validated modal and track whether each session\'s attendance is recorded.',
                    preferredPlacement: 'right',
                    isSidebarItem: true
                },
                {
                    selector: '[data-tour-id="sidebar-inst-attendance"]',
                    title: 'Sidebar: Attendance Record',
                    recap: 'Mark attendance with keyboard shortcuts, auto-scroll, and unlock-to-edit confirmation.',
                    text: 'Attendance Record supports rapid roll-call (P/A/L/E keys), instant scroll-to-next student, full-screen view, and confirmed edit unlock on locked sessions.',
                    preferredPlacement: 'right',
                    isSidebarItem: true
                },
                {
                    selector: '[data-tour-id="sidebar-inst-components"]',
                    title: 'Sidebar: Grading Weights',
                    recap: 'Configure Quizzes, Activities, Exams, and max scores totaling 100%.',
                    text: 'Grading Weights lets you define class grading components and maximum scores using quick presets and a live 100% weight visualizer.',
                    preferredPlacement: 'right',
                    isSidebarItem: true
                },
                {
                    selector: '[data-tour-id="sidebar-inst-grades"]',
                    title: 'Sidebar: Enter Scores',
                    recap: 'Enter scores, see System Calculated grades, set Actual Final Grades, and Finalize.',
                    text: 'Enter Scores provides a spreadsheet matrix showing live System Calculated grades alongside optional Actual Final Grade input and direct Finalize & Lock.',
                    preferredPlacement: 'right',
                    isSidebarItem: true
                },
                {
                    selector: '[data-tour-id="sidebar-inst-finalize"]',
                    title: 'Sidebar: Finalize & Lock',
                    recap: 'Review calculated vs saved final grades and lock or unlock the gradebook.',
                    text: 'Finalize & Lock lets you review class-wide outcomes, preview the final table in full screen, and lock or unlock finalized grades.',
                    preferredPlacement: 'right',
                    isSidebarItem: true
                }
            ];
        }

        function getPageMeta() {
            const deanPages = {
                'dashboard.php': {
                    label: 'Admin Portal',
                    question: 'Would you like a quick tour — covering the Executive Dashboard and every sidebar module?'
                },
                'students.php': {
                    label: 'Student Directory',
                    question: 'Would you like a quick tour of how to search, filter by section, and inspect registered students?'
                },
                'subjects.php': {
                    label: 'Subject Catalog',
                    question: 'Would you like a quick tour of how to browse subjects and view assigned professors and enrolled students?'
                },
                'classes.php': {
                    label: 'Class Offerings',
                    question: 'Would you like a quick tour of how to filter class sections and audit grading setup readiness?'
                },
                'instructors.php': {
                    label: 'Faculty & Instructors',
                    question: 'Would you like a quick tour of how to view faculty workload, open professor records, and manage accounts?'
                },
                'instructor-records.php': {
                    label: 'Instructor Records',
                    question: 'Would you like a quick tour of how to inspect professor grades, filter attendance by date, and use full screen?'
                },
                'attendance.php': {
                    label: 'Attendance Audit',
                    question: 'Would you like a quick tour of how to monitor attendance rates, filter logs by date, and inspect records in full screen?'
                },
                'grades.php': {
                    label: 'Gradebook Audit',
                    question: 'Would you like a quick tour of how to inspect class pass rates, component scores, and finalized grades?'
                },
                'administrators.php': {
                    label: 'System Administrator & RBAC',
                    question: 'Would you like a quick tour of how to provision admin accounts with checkbox RBAC permissions and audit logs?'
                }
            };

            const instPages = {
                'dashboard.php': {
                    label: 'Faculty Portal',
                    question: 'Would you like a quick tour — covering your Faculty Dashboard and every sidebar tool?'
                },
                'classes.php': {
                    label: 'My Assigned Classes',
                    question: 'Would you like a quick tour of your assigned classes and quick management shortcuts?'
                },
                'students.php': {
                    label: 'Class Rosters',
                    question: 'Would you like a quick tour of how to manage enrolled students, add multiple students at once, and use full screen?'
                },
                'sessions.php': {
                    label: 'Class Sessions',
                    question: 'Would you like a quick tour of how to schedule validated class meetings and inspect session attendance status?'
                },
                'attendance.php': {
                    label: 'Record Attendance',
                    question: 'Would you like a quick tour of rapid roll-call attendance, full-screen mode, and unlocking saved attendance?'
                },
                'grading-components.php': {
                    label: 'Grading Components',
                    question: 'Would you like a quick tour of how to configure component weights to 100% using quick presets?'
                },
                'grades.php': {
                    label: 'Enter Grades',
                    question: 'Would you like a quick tour of the grade matrix, System Calculated grades, Actual Final Grade input, and direct Finalize?'
                },
                'finalize-grades.php': {
                    label: 'Finalize Grades',
                    question: 'Would you like a quick tour of how to review calculated outcomes and lock or unlock final grades?'
                }
            };

            const map = role === 'dean' ? deanPages : instPages;
            return map[currentPage] || {
                label: role === 'dean' ? 'Admin Portal' : 'Faculty Portal',
                question: 'Would you like a quick tour of how to use this workspace?'
            };
        }

        function buildSteps() {
            let rawSteps = [];

            if (role === 'dean') {
                if (currentPage === 'dashboard.php') {
                    rawSteps = [
                        {
                            selector: '[data-tour-id="dean-header"]',
                            title: 'Executive Dashboard',
                            recap: 'Monitor institutional overview and jump straight to Grade Reports.',
                            text: 'Welcome to the Admin Portal home. Monitor institutional metrics here or jump straight to Grade Reports.'
                        },
                        {
                            selector: '[data-tour-id="dean-kpis"]',
                            title: 'Institutional KPIs',
                            recap: 'Track total students, faculty, active classes, and campus pass rate.',
                            text: 'Track total students, active faculty members, class offerings, and the campus pass rate at a glance — click any card to open its directory.'
                        },
                        {
                            selector: '[data-tour-id="dean-distribution"]',
                            title: 'Grade Outcome Distribution',
                            recap: 'Inspect Passed, Failed, and Pending record shares across all classes.',
                            text: 'Review the live breakdown of Passed, Failed, and Pending student grade records across all active sections.'
                        },
                        {
                            selector: '[data-tour-id="dean-quick-oversight"]',
                            title: 'Quick Oversight Actions',
                            recap: 'Jump straight into classes, faculty, attendance, grade audits, and RBAC.',
                            text: 'Jump directly into Class Offerings, Faculty & Workload, Attendance Audits, Gradebook Audits, or System Administration.'
                        },
                        {
                            selector: '[data-tour-id="dean-recent-classes"]',
                            title: 'Active Class Offerings',
                            recap: 'Inspect recent sections, assigned instructors, enrollment, and sessions.',
                            text: 'Inspect recently offered courses, assigned instructors, enrollment load, and total scheduled sessions.'
                        }
                    ].concat(getSidebarStepsForRole(), [
                        {
                            selector: '[data-tour-id="topbar-actions"]',
                            title: 'Notifications & Profile Menu',
                            recap: 'Check alerts or open your profile menu anytime to replay the Quick Tour.',
                            text: 'Check real-time notifications here, or open your profile menu anytime to replay this Quick Tour on any page or sign out.'
                        }
                    ]);
                } else if (currentPage === 'students.php') {
                    rawSteps = [
                        {
                            selector: '.page-header-row',
                            title: 'Student Directory Overview',
                            recap: 'Inspect total registered students across all active sections.',
                            text: 'This directory lists every registered student in the system along with the total number of matched records.'
                        },
                        {
                            selector: '.main-content .card.mb-4',
                            title: 'Live Search & Section Filter',
                            recap: 'Filter students instantly by name, student #, email, or year & section.',
                            text: 'Type to live-search by student number, name, or email, or narrow the list by a specific Year & Section.'
                        },
                        {
                            selector: '#deanStudentsTable',
                            title: 'Registered Students Table',
                            recap: 'Review student numbers, sections, accounts, enrolled classes, and status.',
                            text: 'Inspect each student\'s ID, full name, section assignment, account handle, enrolled class load, and active status.'
                        }
                    ];
                } else if (currentPage === 'subjects.php') {
                    rawSteps = [
                        {
                            selector: '.page-header-row',
                            title: 'Subject Catalog & Drill-Down',
                            recap: 'View curriculum subjects or inspect a selected subject\'s summary.',
                            text: 'Browse all curriculum subjects here. Clicking any subject drills down into its assigned professors and complete student roster.'
                        },
                        {
                            selector: '.main-content .card.mb-4',
                            title: 'Search or Assigned Professors',
                            recap: 'Search subjects by code/title or inspect professors handling the selected course.',
                            text: 'Search subjects by code or title in the catalog, or view the Assigned Professors & Class Offerings card when inspecting a subject.'
                        },
                        {
                            selector: '#deanSubjectsTable, #subjectStudentsCard',
                            title: 'Subjects List / Enrolled Students',
                            recap: 'Click any row to open its roster, or search and expand students in full screen.',
                            text: 'Click any subject row or View Roster button to explore its students, or use live search and Full Screen inside a subject\'s student roster.'
                        }
                    ];
                } else if (currentPage === 'classes.php') {
                    rawSteps = [
                        {
                            selector: '.page-header-row',
                            title: 'Class Offerings',
                            recap: 'Inspect total scheduled class sections across terms.',
                            text: 'Review all scheduled course offerings, teaching load, and grading setup completeness across academic terms.'
                        },
                        {
                            selector: '.main-content .card.mb-4',
                            title: 'Term & Live Table Filters',
                            recap: 'Filter classes live by subject/instructor or by Academic Year and Semester.',
                            text: 'Filter instantly by subject code or instructor name, or select a specific Academic Year and Semester.'
                        },
                        {
                            selector: '#deanClassesTable',
                            title: 'Class Setup & Audit Actions',
                            recap: 'Check 100% grading readiness and jump to Attendance or Grades audits.',
                            text: 'Verify passing thresholds, enrollment, session counts, and 100% Ready grading status, or jump directly to Attendance and Grades audits.'
                        }
                    ];
                } else if (currentPage === 'instructors.php') {
                    rawSteps = [
                        {
                            selector: '.page-header-row',
                            title: 'Faculty & Instructors Header',
                            recap: 'Review faculty count or click Add Account to create a new professor.',
                            text: 'Manage all faculty members here. Authorized admins can click Add Account to provision a new professor account.'
                        },
                        {
                            selector: '.main-content .card.mb-4',
                            title: 'Search & Department Filter',
                            recap: 'Search faculty live or filter by academic department.',
                            text: 'Search professors live by name, username, or email, or narrow down the directory by Department.'
                        },
                        {
                            selector: '#deanInstructorsCard',
                            title: 'Faculty Directory & Full Screen',
                            recap: 'Inspect workload, open professor Records, Manage accounts, or expand Full Screen.',
                            text: 'Click Records to inspect a professor\'s classes, grades, and attendance logs, click Manage to edit credentials, or expand into Full Screen.'
                        }
                    ];
                } else if (currentPage === 'instructor-records.php') {
                    rawSteps = [
                        {
                            selector: '.page-header-row',
                            title: 'Professor Profile Summary',
                            recap: 'Review the selected instructor\'s department, account status, and assigned classes.',
                            text: 'View the selected professor\'s profile details, status, and total assigned classes in read-only audit mode.'
                        },
                        {
                            selector: '.main-content .card.mb-4',
                            title: 'Class Selector',
                            recap: 'Switch between any class section taught by this professor.',
                            text: 'Use this dropdown to switch between the professor\'s assigned class sections.'
                        },
                        {
                            selector: '#instructorGradesRecordsCard',
                            title: 'Student Grades & Full Screen',
                            recap: 'Search student scores, view N/A or college grades, and expand to Full Screen.',
                            text: 'Inspect every student\'s component scores, attendance rate, and finalized college grade. Use Quick Filter or click Full Screen for wider review.'
                        },
                        {
                            selector: '#instructorAttendanceRecordsCard',
                            title: 'Attendance Log, Date Filter & Full Screen',
                            recap: 'Filter attendance by specific date or date range right inside Full Screen.',
                            text: 'Filter attendance logs by a Specific Session Date or From/To Date range — updates load in-place so Full Screen stays active while you filter.'
                        }
                    ];
                } else if (currentPage === 'attendance.php') {
                    rawSteps = [
                        {
                            selector: '.page-header-row',
                            title: 'Attendance Audit Overview',
                            recap: 'Audit institution-wide attendance compliance across all classes.',
                            text: 'Monitor cross-departmental attendance logs and total matched entries from this executive audit view.'
                        },
                        {
                            selector: '.main-content .row.g-3.mb-4',
                            title: 'Attendance Compliance KPIs',
                            recap: 'Track overall attendance rate alongside Present, Absent, Late, and Excused counts.',
                            text: 'Track the live institutional attendance rate along with Present, Absent, and Late/Excused counts for your selected filters.'
                        },
                        {
                            selector: '.main-content .card.mb-4',
                            title: 'Class, Status & Date Filters',
                            recap: 'Filter attendance logs by class, status, month-grouped date, or live search.',
                            text: 'Narrow down records by Class, Attendance Status, Specific Session Date, or type in the live search box.'
                        },
                        {
                            selector: '#deanAttendanceRecordsCard',
                            title: 'Attendance Records & Full Screen',
                            recap: 'Review recorded entries and expand into Full Screen for comfortable auditing.',
                            text: 'Inspect session dates, student attendance badges, and timestamps, or click Full Screen for an expanded view.'
                        }
                    ];
                } else if (currentPage === 'grades.php') {
                    rawSteps = [
                        {
                            selector: '.page-header-row',
                            title: 'Gradebook Audit Header',
                            recap: 'Inspect class gradebook records and the class passing threshold.',
                            text: 'Audit component scores, finalized college grades, and passing thresholds across every offered class.'
                        },
                        {
                            selector: '.main-content .card.mb-4',
                            title: 'Class, Status & Student Filters',
                            recap: 'Switch classes, filter Pass/Fail/Pending outcomes, or search students.',
                            text: 'Select a class section, filter by Passed, Failed, or Pending status, or search directly by student name or number.'
                        },
                        {
                            selector: '.main-content .row.g-3.mb-4',
                            title: 'Class Performance KPIs',
                            recap: 'Review true class Pass Rate, enrollment, below-threshold, and pending counts.',
                            text: 'See the unfiltered Class Pass Rate, total enrollment, below-threshold failures, and pending grades at a glance.'
                        },
                        {
                            selector: '#deanGradebookRecordsCard',
                            title: 'Gradebook Records & Full Screen',
                            recap: 'Inspect scores, muted N/A for empty fields, finalized grades, and Full Screen.',
                            text: 'Review component scores, college grades (showing N/A when ungraded), status badges, and finalization timestamps — or expand to Full Screen.'
                        }
                    ];
                } else if (currentPage === 'administrators.php') {
                    rawSteps = [
                        {
                            selector: '.page-header-row',
                            title: 'System Administrator & RBAC',
                            recap: 'Click Create Admin Account to open the 4-step RBAC provisioning wizard.',
                            text: 'Manage administrator accounts and Role-Based Access Control here. Click Create Admin Account to open the 4-step wizard with live validation.'
                        },
                        {
                            selector: '.main-content .row.g-3.mb-4',
                            title: 'RBAC Overview Metrics',
                            recap: 'Track total, active, Full Access, and custom least-privilege admin accounts.',
                            text: 'See how many total administrators are active, how many have unrestricted Full Access, and how many use scoped Custom RBAC.'
                        },
                        {
                            selector: '#adminAccountsCard',
                            title: 'Administrators & RBAC Scopes',
                            recap: 'Inspect assigned permission chips, click Edit & RBAC, or toggle status.',
                            text: 'Review each administrator\'s granted permission badges, click Edit & RBAC to update permissions in real time, or activate/deactivate accounts.'
                        },
                        {
                            selector: '.main-content .card:last-of-type',
                            title: 'Administrator & RBAC Audit Trail',
                            recap: 'Every account creation, permission change, and status toggle is logged.',
                            text: 'For database assurance, every admin creation, RBAC scope update, and status change is permanently recorded in this audit log.'
                        }
                    ];
                }
            } else if (role === 'instructor') {
                if (currentPage === 'dashboard.php') {
                    rawSteps = [
                        {
                            selector: '[data-tour-id="inst-header"]',
                            title: 'Faculty Dashboard',
                            recap: 'Create a New Session or jump straight into Enter Grades from the header.',
                            text: 'Welcome to your Faculty Portal. Create a New Session or jump directly into Enter Grades from these quick action buttons.'
                        },
                        {
                            selector: '[data-tour-id="inst-kpis"]',
                            title: 'Teaching Overview KPIs',
                            recap: 'Track assigned classes, students, today\'s sessions, and pending grades.',
                            text: 'Check your assigned classes, enrolled students, today\'s scheduled sessions, and pending unfinalized grades at a glance.'
                        },
                        {
                            selector: '[data-tour-id="inst-workflow"]',
                            title: 'Quick Faculty Workflow',
                            recap: 'Follow rosters, sessions, 100% grading weights, and finalize & lock.',
                            text: 'Follow the complete grading workflow: manage Class Rosters, schedule Class Sessions, set 100% Grading Weights, and Finalize & Lock grades.'
                        },
                        {
                            selector: '[data-tour-id="inst-classes-table"]',
                            title: 'Assigned Classes',
                            recap: 'Open Attendance roll-call or Grade Entry directly beside each class.',
                            text: 'Open Attendance or Grades beside any class to take rapid roll-call attendance or enter component scores and actual final grades.'
                        }
                    ].concat(getSidebarStepsForRole(), [
                        {
                            selector: '[data-tour-id="topbar-actions"]',
                            title: 'Notifications & Profile Menu',
                            recap: 'View notifications or open your profile menu anytime to replay this tour.',
                            text: 'Review notifications here, or click your profile menu anytime to replay this Quick Tour on any page or sign out.'
                        }
                    ]);
                } else if (currentPage === 'classes.php') {
                    rawSteps = [
                        {
                            selector: '.page-header-row',
                            title: 'My Assigned Classes',
                            recap: 'Overview of all course sections assigned to your faculty profile.',
                            text: 'View all courses assigned to you along with total active classes this term.'
                        },
                        {
                            selector: '#classesTable',
                            title: 'Class Roster & Quick Shortcuts',
                            recap: 'Check grading readiness and jump directly to Roster, Attendance, or Scores.',
                            text: 'Verify enrollment, sessions, 100% grading readiness, and passing marks, then launch Roster, Attendance, or Score Entry directly from each row.'
                        }
                    ];
                } else if (currentPage === 'students.php') {
                    rawSteps = [
                        {
                            selector: '.row.align-items-center.mb-4, .page-header-row',
                            title: 'Class Rosters & Student Enrollment',
                            recap: 'Enroll single or multiple students at once, or bulk-import via Excel/CSV.',
                            text: 'Manage student enrollments here — add multiple students in one form or upload an Excel/CSV roster.'
                        },
                        {
                            selector: '.main-content .card.mb-4',
                            title: 'Class Selector & Exports',
                            recap: 'Switch between assigned classes or export your roster to Excel/CSV.',
                            text: 'Select which class roster to manage and export your class roster or download the bulk upload template.'
                        },
                        {
                            selector: '#classRosterCard',
                            title: 'Enrolled Students & Full Screen',
                            recap: 'Search students live, manage enrollments, and expand into Full Screen.',
                            text: 'Filter students live, view enrollment details, or click Full Screen to inspect large class rosters comfortably.'
                        }
                    ];
                } else if (currentPage === 'sessions.php') {
                    rawSteps = [
                        {
                            selector: '.page-header-row, .row.align-items-center.mb-4',
                            title: 'Class Sessions & Scheduling',
                            recap: 'Click Schedule New Meeting to open the validated session modal.',
                            text: 'Schedule new meeting dates and times using the validated Schedule New Meeting modal right from the header.'
                        },
                        {
                            selector: '.main-content .card.mb-4',
                            title: 'Class Selector',
                            recap: 'Choose which assigned class section to view or schedule meetings for.',
                            text: 'Select a class section here to load its meeting schedule and attendance recording history.'
                        },
                        {
                            selector: '#sessionsHistoryCard',
                            title: 'Meeting History & Lock Status',
                            recap: 'See recorded/locked sessions, launch Attendance, or view in Full Screen.',
                            text: 'Review all scheduled sessions, see whether attendance is Recorded & Locked or Pending, jump to Attendance, or expand to Full Screen.'
                        }
                    ];
                } else if (currentPage === 'attendance.php') {
                    rawSteps = [
                        {
                            selector: '.page-header-row',
                            title: 'Record Attendance Header',
                            recap: 'Mark session attendance; absence alerts notify students automatically.',
                            text: 'Record and review student attendance per meeting session. Marking a student Absent automatically logs an absence alert.'
                        },
                        {
                            selector: '.main-content .card.mb-4',
                            title: 'Class & Session Selector',
                            recap: 'Pick the class and meeting date, or export attendance to Excel/CSV.',
                            text: 'Choose the Class Section and Meeting Session to record or inspect, or click Export Excel to download the attendance sheet.'
                        },
                        {
                            selector: '.main-content .row.g-3.mb-4',
                            title: 'Live Session Attendance KPIs',
                            recap: 'Watch Present, Absent, Late, Excused counts and rate update live.',
                            text: 'These summary cards update live as you mark each student before saving.'
                        },
                        {
                            selector: '#attendanceRosterCard',
                            title: 'Rapid Roll-Call, Lock & Edit Unlock',
                            recap: 'Use P/A/L/E keys with auto-scroll, Full Screen, or Edit Saved Attendance.',
                            text: 'Click status pills or press P, A, L, E keys to advance automatically through the roster. If a session is locked, click Edit Saved Attendance to confirm unlocking.'
                        }
                    ];
                } else if (currentPage === 'grading-components.php') {
                    rawSteps = [
                        {
                            selector: '.row.align-items-center.mb-4, .page-header-row',
                            title: 'Grading Components Configuration',
                            recap: 'Configure component weights to total exactly 100% before finalizing.',
                            text: 'Define how student final grades are weighted (e.g., Quizzes, Exams, Activities) and jump quickly to Enter Grades or Finalize.'
                        },
                        {
                            selector: '.main-content .card.mb-4',
                            title: 'Select Class',
                            recap: 'Pick a class to view or configure its grading component weights.',
                            text: 'Choose a class section here to inspect or edit its grading components (read-only once finalized).'
                        },
                        {
                            selector: '.weight-progress-segmented',
                            title: '100% Weight Visualizer & Presets',
                            recap: 'Visualize weight distribution and click Quick Presets to fill forms fast.',
                            text: 'This segmented bar tracks your configured weight toward 100%. Use the Quick Preset badges right below it to populate common components instantly.'
                        },
                        {
                            selector: '.main-content .card:last-of-type',
                            title: 'Configured Components Table',
                            recap: 'Edit or remove components (protected against shrinking max below recorded scores).',
                            text: 'Review, edit, or delete existing components here. Components lock automatically once the class gradebook is finalized.'
                        }
                    ];
                } else if (currentPage === 'grades.php') {
                    rawSteps = [
                        {
                            selector: '.row.align-items-center.mb-4, .page-header-row',
                            title: 'Enter Grades Overview',
                            recap: 'Record scores, view System Calculated grades, set Actual Grades, and Finalize.',
                            text: 'Enter component scores, compare against System Calculated grades, optionally input Actual Final Grades, and finalize directly.'
                        },
                        {
                            selector: '.main-content .card.mb-4',
                            title: 'Class Selector & Excel Export',
                            recap: 'Switch classes or export the grade matrix as an Excel/CSV file.',
                            text: 'Select the class section you are grading or export the complete class grade sheet to Excel/CSV.'
                        },
                        {
                            selector: '#gradeMatrixCard',
                            title: 'Grade Entry Matrix & Direct Finalize',
                            recap: 'Use Arrow/Enter keys, see System Calculated vs Actual Final Grade, Save or Finalize & Lock.',
                            text: 'Navigate cells with Arrow/Enter keys, see live System Calculated grades alongside optional Actual Final Grade inputs, expand Full Screen, and click Save All Grades or Finalize & Lock.'
                        }
                    ];
                } else if (currentPage === 'finalize-grades.php') {
                    rawSteps = [
                        {
                            selector: '.row.align-items-center.mb-4, .page-header-row',
                            title: 'Finalize & Lock Grades',
                            recap: 'Review final grade outcomes and lock or unlock the gradebook.',
                            text: 'Review computed outcomes across the entire class and lock or unlock final grades via the confirmation modal.'
                        },
                        {
                            selector: '.main-content .row.g-3.mb-4',
                            title: 'Class Outcome Summary',
                            recap: 'Check enrolled total, Passing, Failing, and Pending counts at a glance.',
                            text: 'Verify the total enrolled students, passing rate, failing count, and any remaining pending grades before locking.'
                        },
                        {
                            selector: '#finalizeGradesReviewCard',
                            title: 'Final Calculation Table & Lock Controls',
                            recap: 'Compare System Calculated vs Actual/Saved grades, preview Full Screen, and Finalize or Unlock.',
                            text: 'Compare System Calculated grades against Actual/Saved final grades, preview in Full Screen, and commit or unlock finalized grades.'
                        }
                    ];
                }
            }

            // Append Topbar Profile/Notifications step on sub-pages if not already present
            const hasTopbarStep = rawSteps.some(s => s.selector === '[data-tour-id="topbar-actions"]');
            if (rawSteps.length > 0 && !hasTopbarStep) {
                rawSteps.push({
                    selector: '[data-tour-id="topbar-actions"]',
                    title: 'Notifications & Profile Menu',
                    recap: 'Check alerts or open your profile menu anytime to replay the Quick Tour.',
                    text: 'Check real-time notifications here, or open your profile menu anytime to replay this Quick Tour or sign out.'
                });
            }

            // Generic fallback if a page didn't match above
            if (rawSteps.length === 0) {
                rawSteps = [
                    {
                        selector: '.page-header-row, .row.align-items-center.mb-4',
                        title: 'Page Overview & Actions',
                        recap: 'See the active workspace title and primary actions at the top.',
                        text: 'This header shows your current workspace and primary actions.'
                    },
                    {
                        selector: '.main-content .card',
                        title: 'Interactive Workspace',
                        recap: 'Filter records, search live, and expand tables into Full Screen view.',
                        text: 'Filter records, search tables live, or click Full Screen on supported tables to review records comfortably.'
                    },
                    {
                        selector: '[data-tour-id="topbar-actions"]',
                        title: 'Notifications & Profile Menu',
                        recap: 'Check alerts or open your profile menu anytime to replay this tour.',
                        text: 'Check notifications here, or open your profile dropdown anytime to replay this Quick Tour or sign out.'
                    }
                ];
            }

            // Keep steps whose target exists in DOM (sidebar items are kept even if mobile drawer is currently closed!)
            return rawSteps.filter(function (step) {
                const el = document.querySelector(step.selector);
                if (!el) return false;
                if (step.isSidebarItem) return true;
                const rect = el.getBoundingClientRect();
                return rect.width > 0 && rect.height > 0;
            });
        }

        let activeSteps = [];
        let stepIndex = 0;
        let isRunning = false;
        let welcomeEl = null;
        let recapEl = null;
        let maskTop = null;
        let maskBottom = null;
        let maskLeft = null;
        let maskRight = null;
        let frameEl = null;
        let ghostFrames = [];
        let trailSvg = null;
        let popoverEl = null;
        let currentRect = null;
        let activeZoomEl = null;
        let animRafId = null;
        let scrollTimer = null;
        let tourOpenedMobileSidebar = false;

        function markTourSeen() {
            try { localStorage.setItem(STORAGE_KEY, '1'); } catch (e) { /* ignore */ }
        }

        function hasSeenTour() {
            try { return localStorage.getItem(STORAGE_KEY) === '1'; } catch (e) { return false; }
        }

        function easeInOutCubic(t) {
            return t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2;
        }

        function lerp(a, b, t) {
            return a + (b - a) * t;
        }

        function quadBezier(p0, p1, p2, t) {
            const inv = 1 - t;
            return inv * inv * p0 + 2 * inv * t * p1 + t * t * p2;
        }

        function isTransparentBg(el) {
            const bg = window.getComputedStyle(el).backgroundColor || '';
            return bg === '' || bg === 'transparent' || bg === 'rgba(0, 0, 0, 0)';
        }

        function setMobileSidebarOpen(open) {
            if (!sidebarEl) return;
            if (open && isMobileLayout()) {
                if (!sidebarEl.classList.contains('show')) {
                    sidebarEl.classList.add('show');
                    if (sidebarOverlayEl) sidebarOverlayEl.classList.add('show');
                    tourOpenedMobileSidebar = true;
                }
            } else if (!open && tourOpenedMobileSidebar) {
                sidebarEl.classList.remove('show');
                if (sidebarOverlayEl) sidebarOverlayEl.classList.remove('show');
                tourOpenedMobileSidebar = false;
            }
        }

        function releaseActiveZoom() {
            if (activeZoomEl) {
                activeZoomEl.style.transform = '';
                activeZoomEl.style.transformOrigin = '';
                activeZoomEl.classList.remove('ams-tour-zoom-active', 'ams-tour-zoom-surface');
                activeZoomEl = null;
            }
            if (sidebarEl) {
                sidebarEl.classList.remove('ams-tour-sidebar-lift');
            }
            if (topbarEl) {
                topbarEl.classList.remove('ams-tour-topbar-lift');
            }
        }

        /**
         * Compute safe in-place optical zoom scale + transform-origin so the highlighted
         * element zooms right where it sits without ever overlapping the sidebar or
         * clipping outside the viewport on desktop, tablet, or mobile.
         */
        function computeInPlaceZoom(el) {
            if (REDUCED_MOTION) {
                return { scale: 1, origin: 'center center' };
            }

            const vw = window.innerWidth;
            const vh = window.innerHeight;
            const rect = el.getBoundingClientRect();

            // Individual sidebar navigation link zooms crisply from left center
            if (sidebarEl && sidebarEl.contains(el) && el !== sidebarEl) {
                return { scale: 1.045, origin: 'left center' };
            }
            if (el === sidebarEl) {
                return { scale: 1.02, origin: 'left center' };
            }
            if (el.closest('.topbar')) {
                if (el.id === 'sidebarToggle') {
                    return { scale: 1.14, origin: 'left center' };
                }
                return { scale: vw < 576 ? 1.06 : 1.11, origin: 'right center' };
            }

            // Main content sections stay strictly inside the content lane
            const sidebarRight = (!isMobileLayout() && sidebarEl) ? sidebarEl.getBoundingClientRect().right : 0;
            const minSafeLeft = sidebarRight + 10;
            const maxSafeRight = vw - 10;
            const availLeft = Math.max(0, rect.left - minSafeLeft);
            const availRight = Math.max(0, maxSafeRight - rect.right);
            const totalSlackW = availLeft + availRight;

            let desired = 1.032;
            if (vw < 576) {
                desired = rect.width < 260 ? 1.045 : 1.018;
            } else if (vw < 992) {
                desired = rect.width < 420 ? 1.055 : 1.025;
            } else {
                desired = rect.width < 420 ? 1.075 : (rect.width < 760 ? 1.05 : 1.03);
            }

            const maxByWidth = rect.width > 0 ? (rect.width + Math.max(0, totalSlackW - 4)) / rect.width : 1;
            const availH = Math.max(120, vh - 190);
            const maxByHeight = rect.height > 0 ? Math.max(1.01, availH / rect.height) : 1;
            const scale = Math.max(1.012, Math.min(desired, maxByWidth, maxByHeight));

            const originX = totalSlackW > 2
                ? Math.round(Math.max(0, Math.min(100, (availLeft / totalSlackW) * 100)))
                : 50;

            return {
                scale: scale,
                origin: `${originX}% 50%`
            };
        }

        function computeSpotlightRect(el) {
            const vw = window.innerWidth;
            const vh = window.innerHeight;
            const rect = el.getBoundingClientRect();
            const isSidebarChild = Boolean(sidebarEl && sidebarEl.contains(el) && el !== sidebarEl);
            const pad = isSidebarChild ? 4 : (vw < 576 ? 5 : 8);
            const top = Math.max(4, rect.top - pad);
            const left = Math.max(4, rect.left - pad);
            const right = Math.min(vw - 4, rect.right + pad);
            const bottom = Math.min(vh - 4, rect.bottom + pad);
            return {
                top: top,
                left: left,
                right: right,
                bottom: bottom,
                width: Math.max(0, right - left),
                height: Math.max(0, bottom - top)
            };
        }

        function removeSpotlightNodes() {
            const nodes = [maskTop, maskBottom, maskLeft, maskRight, frameEl, trailSvg, popoverEl].concat(ghostFrames);
            nodes.forEach(function (node) {
                if (node && node.parentNode) node.parentNode.removeChild(node);
            });
            maskTop = maskBottom = maskLeft = maskRight = frameEl = trailSvg = popoverEl = null;
            ghostFrames = [];
            currentRect = null;
        }

        function teardownAll() {
            isRunning = false;
            if (animRafId) {
                cancelAnimationFrame(animRafId);
                animRafId = null;
            }
            if (scrollTimer) {
                clearTimeout(scrollTimer);
                scrollTimer = null;
            }
            releaseActiveZoom();
            setMobileSidebarOpen(false);
            removeSpotlightNodes();
            [welcomeEl, recapEl].forEach(function (node) {
                if (node && node.parentNode) node.parentNode.removeChild(node);
            });
            welcomeEl = recapEl = null;
            body.classList.remove('ams-tour-open');
            window.removeEventListener('resize', handleViewportChange);
            window.removeEventListener('orientationchange', handleViewportChange);
            document.removeEventListener('keydown', handleTourKeydown);
        }

        function handleTourKeydown(e) {
            if (!isRunning && !welcomeEl && !recapEl) return;
            if (e.key === 'Escape') {
                e.preventDefault();
                markTourSeen();
                teardownAll();
            } else if (isRunning && (e.key === 'ArrowRight' || e.key === 'Enter')) {
                e.preventDefault();
                if (stepIndex < activeSteps.length - 1) {
                    goToStep(stepIndex + 1);
                } else {
                    finishTourWithRecap();
                }
            } else if (isRunning && e.key === 'ArrowLeft' && stepIndex > 0) {
                e.preventDefault();
                goToStep(stepIndex - 1);
            }
        }

        function ensureSpotlightDom() {
            if (maskTop) return;
            maskTop = document.createElement('div');
            maskBottom = document.createElement('div');
            maskLeft = document.createElement('div');
            maskRight = document.createElement('div');
            [maskTop, maskBottom, maskLeft, maskRight].forEach(function (panel) {
                panel.className = 'ams-tour-mask-panel';
                document.body.appendChild(panel);
            });

            ghostFrames = [0, 1, 2].map(function (idx) {
                const g = document.createElement('div');
                g.className = `ams-tour-ghost-frame ghost-${idx + 1}`;
                document.body.appendChild(g);
                return g;
            });

            const svgNS = 'http://www.w3.org/2000/svg';
            trailSvg = document.createElementNS(svgNS, 'svg');
            trailSvg.setAttribute('class', 'ams-tour-trail-svg');
            trailSvg.setAttribute('aria-hidden', 'true');
            trailSvg.innerHTML = `
                <defs>
                    <filter id="amsTourGlow" x="-40%" y="-40%" width="180%" height="180%">
                        <feGaussianBlur stdDeviation="3.5" result="blur"/>
                        <feMerge>
                            <feMergeNode in="blur"/>
                            <feMergeNode in="SourceGraphic"/>
                        </feMerge>
                    </filter>
                    <linearGradient id="amsTourTrailGrad" x1="0%" y1="0%" x2="100%" y2="0%">
                        <stop offset="0%" stop-color="#34d399" stop-opacity="0.12"/>
                        <stop offset="55%" stop-color="#10b981" stop-opacity="0.88"/>
                        <stop offset="100%" stop-color="#ecfdf5" stop-opacity="1"/>
                    </linearGradient>
                </defs>
                <path class="ams-tour-trail-glow" fill="none" stroke="url(#amsTourTrailGrad)" stroke-width="5" stroke-linecap="round" filter="url(#amsTourGlow)" opacity="0"/>
                <path class="ams-tour-trail-core" fill="none" stroke="#ffffff" stroke-width="2" stroke-linecap="round" stroke-dasharray="6 6" opacity="0"/>
                <circle class="ams-tour-trail-comet" r="6" fill="#34d399" stroke="#ffffff" stroke-width="2" filter="url(#amsTourGlow)" opacity="0"/>
            `;
            document.body.appendChild(trailSvg);

            frameEl = document.createElement('div');
            frameEl.className = 'ams-tour-spotlight-frame';
            document.body.appendChild(frameEl);

            popoverEl = document.createElement('div');
            popoverEl.className = 'ams-tour-popover';
            popoverEl.setAttribute('role', 'dialog');
            popoverEl.setAttribute('aria-modal', 'true');
            document.body.appendChild(popoverEl);
        }

        function applySpotlightRect(r) {
            const vw = window.innerWidth;
            const vh = window.innerHeight;
            const right = r.left + r.width;
            const bottom = r.top + r.height;

            maskTop.style.top = '0px';
            maskTop.style.left = '0px';
            maskTop.style.width = `${vw}px`;
            maskTop.style.height = `${Math.max(0, r.top)}px`;

            maskBottom.style.top = `${bottom}px`;
            maskBottom.style.left = '0px';
            maskBottom.style.width = `${vw}px`;
            maskBottom.style.height = `${Math.max(0, vh - bottom)}px`;

            maskLeft.style.top = `${r.top}px`;
            maskLeft.style.left = '0px';
            maskLeft.style.width = `${Math.max(0, r.left)}px`;
            maskLeft.style.height = `${r.height}px`;

            maskRight.style.top = `${r.top}px`;
            maskRight.style.left = `${right}px`;
            maskRight.style.width = `${Math.max(0, vw - right)}px`;
            maskRight.style.height = `${r.height}px`;

            frameEl.style.top = `${r.top}px`;
            frameEl.style.left = `${r.left}px`;
            frameEl.style.width = `${r.width}px`;
            frameEl.style.height = `${r.height}px`;
        }

        function applyPopoverForRect(r, step) {
            const vw = window.innerWidth;
            const vh = window.innerHeight;
            const right = r.left + r.width;
            const bottom = r.top + r.height;
            const popRect = popoverEl.getBoundingClientRect();
            const popW = popRect.width || Math.min(350, vw - 20);
            const popH = popRect.height || 175;
            const gap = vw < 576 ? 12 : 16;

            let placement = step.preferredPlacement || 'bottom';
            let popTop = bottom + gap;
            let popLeft = r.left;

            if (placement === 'right' && (right + gap + popW) <= (vw - 12)) {
                popTop = Math.min(Math.max(16, r.top - 10), Math.max(16, vh - popH - 16));
                popLeft = right + gap;
            } else {
                if (bottom + gap + popH <= vh - 10) {
                    placement = 'bottom';
                    popTop = bottom + gap;
                } else if (r.top - gap - popH >= 10) {
                    placement = 'top';
                    popTop = r.top - gap - popH;
                } else {
                    placement = 'bottom';
                    popTop = Math.max(10, Math.min(vh - popH - 10, bottom + gap));
                }
                popLeft = vw < 576
                    ? Math.round((vw - popW) / 2)
                    : Math.max(12, Math.min(vw - popW - 12, r.left));
            }

            popoverEl.setAttribute('data-placement', placement);
            popoverEl.style.top = `${popTop}px`;
            popoverEl.style.left = `${popLeft}px`;

            const targetCenter = r.left + r.width / 2;
            const arrowOffset = Math.max(18, Math.min(popW - 30, targetCenter - popLeft - 6));
            popoverEl.style.setProperty('--tour-arrow-offset', `${arrowOffset}px`);
        }

        function clearTrail() {
            if (!trailSvg) return;
            const glow = trailSvg.querySelector('.ams-tour-trail-glow');
            const core = trailSvg.querySelector('.ams-tour-trail-core');
            const comet = trailSvg.querySelector('.ams-tour-trail-comet');
            if (glow) glow.setAttribute('opacity', '0');
            if (core) core.setAttribute('opacity', '0');
            if (comet) comet.setAttribute('opacity', '0');
            ghostFrames.forEach(g => { g.style.opacity = '0'; });
        }

        function handleViewportChange() {
            if (!isRunning || !activeSteps[stepIndex]) return;
            const step = activeSteps[stepIndex];
            const el = document.querySelector(step.selector);
            if (!el) return;

            if (step.isSidebarItem) {
                setMobileSidebarOpen(isMobileLayout());
            } else {
                setMobileSidebarOpen(false);
            }

            el.style.transform = '';
            const zoom = computeInPlaceZoom(el);
            el.style.transformOrigin = zoom.origin;
            el.style.transform = zoom.scale > 1.001 ? `scale(${zoom.scale.toFixed(4)})` : '';

            const r = computeSpotlightRect(el);
            currentRect = r;
            applySpotlightRect(r);
            applyPopoverForRect(r, step);
        }

        function renderPopoverContent(step) {
            const isFirst = stepIndex === 0;
            const isLast = stepIndex === activeSteps.length - 1;

            popoverEl.innerHTML = `
                <div class="ams-tour-callout">
                    <div class="ams-tour-callout-header">
                        <span class="ams-tour-callout-title">
                            <i class="bi bi-compass-fill" aria-hidden="true"></i>
                            <span>${step.title}</span>
                        </span>
                        <span class="ams-tour-callout-step">${stepIndex + 1} / ${activeSteps.length}</span>
                    </div>
                    <p class="ams-tour-callout-body">${step.text}</p>
                </div>
                <div class="ams-tour-controls">
                    <div class="ams-tour-controls-left">
                        ${!isFirst ? '<button type="button" class="ams-tour-btn-pill" data-tour-prev>Back</button>' : ''}
                        <button type="button" class="ams-tour-btn-pill" data-tour-skip>Skip</button>
                    </div>
                    <button type="button" class="ams-tour-btn-primary" data-tour-next>${isLast ? 'Finish' : 'Next'}</button>
                </div>
            `;

            const prevBtn = popoverEl.querySelector('[data-tour-prev]');
            const skipBtn = popoverEl.querySelector('[data-tour-skip]');
            const nextBtn = popoverEl.querySelector('[data-tour-next]');

            if (prevBtn) prevBtn.addEventListener('click', () => goToStep(stepIndex - 1));
            if (skipBtn) skipBtn.addEventListener('click', () => { markTourSeen(); teardownAll(); });
            if (nextBtn) {
                nextBtn.addEventListener('click', function () {
                    if (isLast) {
                        finishTourWithRecap();
                    } else {
                        goToStep(stepIndex + 1);
                    }
                });
            }
        }

        function runStepGlideAndInPlaceZoom(prevRect, targetEl, step) {
            if (animRafId) {
                cancelAnimationFrame(animRafId);
                animRafId = null;
            }

            releaseActiveZoom();

            const zoomCfg = computeInPlaceZoom(targetEl);
            const isSidebarChild = Boolean(sidebarEl && sidebarEl.contains(targetEl) && targetEl !== sidebarEl);
            const needsSurface = isTransparentBg(targetEl) && !targetEl.closest('.topbar') && targetEl !== sidebarEl && !isSidebarChild;

            activeZoomEl = targetEl;
            targetEl.classList.add('ams-tour-zoom-active');
            if (needsSurface) targetEl.classList.add('ams-tour-zoom-surface');
            if (isSidebarChild && sidebarEl) {
                sidebarEl.classList.add('ams-tour-sidebar-lift');
            }
            if (targetEl.closest('.topbar') && topbarEl) {
                topbarEl.classList.add('ams-tour-topbar-lift');
            }
            targetEl.style.transformOrigin = zoomCfg.origin;

            const baseRect = computeSpotlightRect(targetEl);
            const fromRect = prevRect || baseRect;

            if (REDUCED_MOTION) {
                targetEl.style.transform = zoomCfg.scale > 1.001 ? `scale(${zoomCfg.scale.toFixed(4)})` : '';
                const r = computeSpotlightRect(targetEl);
                currentRect = r;
                applySpotlightRect(r);
                renderPopoverContent(step);
                popoverEl.classList.remove('is-transitioning');
                applyPopoverForRect(r, step);
                clearTrail();
                return;
            }

            requestAnimationFrame(function () {
                if (activeZoomEl === targetEl && isRunning) {
                    targetEl.style.transform = zoomCfg.scale > 1.001 ? `scale(${zoomCfg.scale.toFixed(4)})` : '';
                }
            });

            const vw = window.innerWidth;
            const vh = window.innerHeight;
            trailSvg.setAttribute('viewBox', `0 0 ${vw} ${vh}`);
            trailSvg.setAttribute('width', vw);
            trailSvg.setAttribute('height', vh);

            const glowPath = trailSvg.querySelector('.ams-tour-trail-glow');
            const corePath = trailSvg.querySelector('.ams-tour-trail-core');
            const cometDot = trailSvg.querySelector('.ams-tour-trail-comet');

            const x1 = fromRect.left + fromRect.width / 2;
            const y1 = fromRect.top + fromRect.height / 2;
            const x2 = baseRect.left + baseRect.width / 2;
            const y2 = baseRect.top + baseRect.height / 2;
            const dx = x2 - x1;
            const dy = y2 - y1;
            const dist = Math.hypot(dx, dy);

            const arcOffset = isSidebarChild ? Math.min(28, Math.max(10, dist * 0.14)) : Math.min(68, Math.max(20, dist * 0.15));
            const nx = dist > 1 ? -dy / dist : 0;
            const ny = dist > 1 ? dx / dist : -1;
            const cx = (x1 + x2) / 2 + nx * arcOffset;
            const cy = (y1 + y2) / 2 + ny * arcOffset;

            const pathD = `M ${x1.toFixed(1)} ${y1.toFixed(1)} Q ${cx.toFixed(1)} ${cy.toFixed(1)} ${x2.toFixed(1)} ${y2.toFixed(1)}`;
            glowPath.setAttribute('d', pathD);
            corePath.setAttribute('d', pathD);
            const pathLen = Math.max(1, glowPath.getTotalLength());
            glowPath.style.strokeDasharray = `${pathLen}`;
            glowPath.style.strokeDashoffset = `${pathLen}`;

            popoverEl.classList.add('is-transitioning');
            frameEl.classList.add('is-gliding');

            const isFirstReveal = !prevRect;
            const duration = isFirstReveal ? 440 : (isSidebarChild ? 420 : 540);
            const startTime = performance.now();

            function tick(now) {
                if (!isRunning) return;
                const rawT = Math.min(1, (now - startTime) / duration);
                const t = easeInOutCubic(rawT);

                const liveTargetRect = computeSpotlightRect(targetEl);
                const interpRect = isFirstReveal
                    ? liveTargetRect
                    : {
                        top: lerp(fromRect.top, liveTargetRect.top, t),
                        left: lerp(fromRect.left, liveTargetRect.left, t),
                        width: lerp(fromRect.width, liveTargetRect.width, t),
                        height: lerp(fromRect.height, liveTargetRect.height, t)
                    };
                currentRect = interpRect;
                applySpotlightRect(interpRect);

                if (!isFirstReveal && dist > 10) {
                    const ghostLags = [0.14, 0.28, 0.42];
                    ghostFrames.forEach(function (g, i) {
                        const gt = easeInOutCubic(Math.max(0, rawT - ghostLags[i]));
                        const gTop = lerp(fromRect.top, liveTargetRect.top, gt);
                        const gLeft = lerp(fromRect.left, liveTargetRect.left, gt);
                        const gW = lerp(fromRect.width, liveTargetRect.width, gt);
                        const gH = lerp(fromRect.height, liveTargetRect.height, gt);
                        const fadeEnv = rawT < 0.84 ? (1 - i * 0.25) * 0.44 : (1 - (rawT - 0.84) / 0.16) * (1 - i * 0.25) * 0.44;
                        g.style.top = `${gTop}px`;
                        g.style.left = `${gLeft}px`;
                        g.style.width = `${gW}px`;
                        g.style.height = `${gH}px`;
                        g.style.opacity = `${Math.max(0, fadeEnv).toFixed(3)}`;
                    });

                    const trailOpacity = rawT < 0.72 ? 0.95 : Math.max(0, (1 - (rawT - 0.72) / 0.28) * 0.95);
                    glowPath.style.strokeDashoffset = `${Math.max(0, pathLen * (1 - t))}`;
                    glowPath.setAttribute('opacity', trailOpacity.toFixed(3));
                    corePath.setAttribute('opacity', (trailOpacity * 0.75).toFixed(3));

                    const px = quadBezier(x1, cx, x2, t);
                    const py = quadBezier(y1, cy, y2, t);
                    cometDot.setAttribute('cx', px.toFixed(1));
                    cometDot.setAttribute('cy', py.toFixed(1));
                    cometDot.setAttribute('opacity', trailOpacity.toFixed(3));
                }

                if (rawT < 1) {
                    animRafId = requestAnimationFrame(tick);
                } else {
                    animRafId = null;
                    frameEl.classList.remove('is-gliding');
                    frameEl.classList.add('is-arrived');
                    setTimeout(() => frameEl && frameEl.classList.remove('is-arrived'), 320);
                    clearTrail();

                    const finalRect = computeSpotlightRect(targetEl);
                    currentRect = finalRect;
                    applySpotlightRect(finalRect);
                    renderPopoverContent(step);
                    applyPopoverForRect(finalRect, step);
                    popoverEl.classList.remove('is-transitioning');
                }
            }

            animRafId = requestAnimationFrame(tick);
        }

        function goToStep(index) {
            stepIndex = index;
            const step = activeSteps[stepIndex];
            const targetEl = document.querySelector(step.selector);
            if (!targetEl) return;

            ensureSpotlightDom();

            const prevRect = currentRect ? Object.assign({}, currentRect) : null;

            // Handle responsive mobile sidebar drawer automatically for sidebar item steps
            if (step.isSidebarItem && isMobileLayout()) {
                const wasClosed = sidebarEl && !sidebarEl.classList.contains('show');
                setMobileSidebarOpen(true);
                if (wasClosed) {
                    if (scrollTimer) clearTimeout(scrollTimer);
                    scrollTimer = setTimeout(function () {
                        targetEl.scrollIntoView({ behavior: 'auto', block: 'nearest' });
                        runStepGlideAndInPlaceZoom(prevRect, targetEl, step);
                    }, REDUCED_MOTION ? 0 : 320);
                    return;
                }
                targetEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                runStepGlideAndInPlaceZoom(prevRect, targetEl, step);
                return;
            }

            // Close mobile sidebar drawer if leaving sidebar steps
            if (!step.isSidebarItem && tourOpenedMobileSidebar) {
                setMobileSidebarOpen(false);
            }

            if (step.isSidebarItem) {
                targetEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                runStepGlideAndInPlaceZoom(prevRect, targetEl, step);
                return;
            }

            const isFixedChrome = targetEl === sidebarEl || Boolean(targetEl.closest('.topbar'));
            if (!isFixedChrome) {
                const r = targetEl.getBoundingClientRect();
                const inComfortZone = r.top >= 76 && r.bottom <= window.innerHeight - 100;
                if (!inComfortZone) {
                    targetEl.scrollIntoView({ behavior: REDUCED_MOTION ? 'auto' : 'smooth', block: 'center', inline: 'nearest' });
                    if (scrollTimer) clearTimeout(scrollTimer);
                    scrollTimer = setTimeout(function () {
                        runStepGlideAndInPlaceZoom(prevRect, targetEl, step);
                    }, REDUCED_MOTION ? 0 : 280);
                    return;
                }
            }

            runStepGlideAndInPlaceZoom(prevRect, targetEl, step);
        }

        function startSpotlightSteps() {
            activeSteps = buildSteps();
            if (activeSteps.length === 0) {
                markTourSeen();
                teardownAll();
                return;
            }
            isRunning = true;
            currentRect = null;
            body.classList.add('ams-tour-open');
            window.addEventListener('resize', handleViewportChange);
            window.addEventListener('orientationchange', handleViewportChange);
            document.addEventListener('keydown', handleTourKeydown);
            goToStep(0);
        }

        function dismissOverlayWithTransition(overlayNode, onDone) {
            if (!overlayNode) {
                if (onDone) onDone();
                return;
            }
            overlayNode.classList.remove('is-visible');
            overlayNode.classList.add('is-leaving');
            setTimeout(function () {
                if (overlayNode && overlayNode.parentNode) {
                    overlayNode.parentNode.removeChild(overlayNode);
                }
                if (onDone) onDone();
            }, REDUCED_MOTION ? 0 : 270);
        }

        function showRecapAndThankYou() {
            const meta = getPageMeta();
            const listItemsHtml = activeSteps.map(function (st, idx) {
                return `
                    <li class="ams-tour-recap-item">
                        <span class="ams-tour-recap-num"><i class="bi bi-check-lg" aria-hidden="true"></i></span>
                        <div>
                            <div class="ams-tour-recap-item-title">${idx + 1}. ${st.title}</div>
                            <div class="ams-tour-recap-item-desc">${st.recap || st.text}</div>
                        </div>
                    </li>
                `;
            }).join('');

            recapEl = document.createElement('div');
            recapEl.className = 'ams-tour-recap-overlay';
            recapEl.setAttribute('role', 'dialog');
            recapEl.setAttribute('aria-modal', 'true');
            recapEl.setAttribute('aria-label', 'Quick Tour Recap');
            recapEl.innerHTML = `
                <div class="ams-tour-recap-card-wrap">
                    <div class="ams-tour-welcome-eyebrow">
                        <i class="bi bi-stars text-success" aria-hidden="true"></i>
                        <span>BSE-SPMS &middot; Tour Complete</span>
                    </div>
                    <div class="ams-tour-recap-hero">
                        <span class="ams-tour-recap-check" aria-hidden="true"><i class="bi bi-check-lg"></i></span>
                        <div class="ams-tour-welcome-bubble flex-grow-1">
                            Thank you for taking the ${meta.label} Quick Tour!
                        </div>
                    </div>
                    <div class="ams-tour-recap-panel">
                        <div class="ams-tour-recap-panel-title">
                            <span>Quick Tour Recap</span>
                            <span class="badge bg-success">${activeSteps.length} Areas Covered</span>
                        </div>
                        <ul class="ams-tour-recap-list">${listItemsHtml}</ul>
                        <div class="ams-tour-recap-note">
                            <i class="bi bi-person-circle text-success fs-6" aria-hidden="true"></i>
                            <span>You can launch a Quick Tour on any sidebar page anytime from your <strong>Profile menu</strong>.</span>
                        </div>
                    </div>
                    <div class="ams-tour-recap-actions">
                        <button type="button" class="ams-tour-btn-pill" data-tour-replay>
                            <i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>Replay Tour
                        </button>
                        <button type="button" class="ams-tour-btn-primary" data-tour-done>
                            Done, start working
                        </button>
                    </div>
                </div>
            `;

            body.classList.add('ams-tour-open');
            document.body.appendChild(recapEl);
            document.addEventListener('keydown', handleTourKeydown);

            requestAnimationFrame(function () {
                requestAnimationFrame(function () {
                    if (recapEl) recapEl.classList.add('is-visible');
                });
            });

            recapEl.querySelector('[data-tour-replay]').addEventListener('click', function () {
                const node = recapEl;
                recapEl = null;
                dismissOverlayWithTransition(node, startSpotlightSteps);
            });

            recapEl.querySelector('[data-tour-done]').addEventListener('click', function () {
                markTourSeen();
                const node = recapEl;
                recapEl = null;
                dismissOverlayWithTransition(node, teardownAll);
            });
        }

        function finishTourWithRecap() {
            markTourSeen();
            isRunning = false;
            releaseActiveZoom();
            setMobileSidebarOpen(false);
            removeSpotlightNodes();
            window.removeEventListener('resize', handleViewportChange);
            window.removeEventListener('orientationchange', handleViewportChange);
            showRecapAndThankYou();
        }

        function showWelcomePrompt() {
            teardownAll();
            activeSteps = buildSteps();
            if (activeSteps.length === 0) return;

            const meta = getPageMeta();

            welcomeEl = document.createElement('div');
            welcomeEl.className = 'ams-tour-welcome-overlay';
            welcomeEl.setAttribute('role', 'dialog');
            welcomeEl.setAttribute('aria-modal', 'true');
            welcomeEl.setAttribute('aria-label', 'Quick Tour Welcome');
            welcomeEl.innerHTML = `
                <div class="ams-tour-welcome-stack">
                    <div class="ams-tour-welcome-eyebrow">
                        <i class="bi bi-compass-fill text-success" aria-hidden="true"></i>
                        <span>BSE-SPMS &middot; Quick Guide</span>
                    </div>
                    <div class="ams-tour-welcome-bubble">Welcome to ${meta.label}!</div>
                    <div class="ams-tour-welcome-bubble">${meta.question}</div>
                    <div class="ams-tour-welcome-actions">
                        <button type="button" class="ams-tour-link-dismiss" data-tour-decline>No thanks</button>
                        <button type="button" class="ams-tour-btn-primary" data-tour-accept>Yes, show me</button>
                    </div>
                </div>
            `;

            body.classList.add('ams-tour-open');
            document.body.appendChild(welcomeEl);
            document.addEventListener('keydown', handleTourKeydown);

            requestAnimationFrame(function () {
                requestAnimationFrame(function () {
                    if (welcomeEl) welcomeEl.classList.add('is-visible');
                });
            });

            welcomeEl.querySelector('[data-tour-decline]').addEventListener('click', function () {
                markTourSeen();
                const node = welcomeEl;
                welcomeEl = null;
                dismissOverlayWithTransition(node, teardownAll);
            });

            welcomeEl.querySelector('[data-tour-accept]').addEventListener('click', function () {
                const node = welcomeEl;
                welcomeEl = null;
                dismissOverlayWithTransition(node, startSpotlightSteps);
            });
        }

        // Profile Dropdown Quick Tour trigger — runs the tailored Quick Tour directly on the current page!
        document.querySelectorAll('[data-tour-trigger]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                document.querySelectorAll('.dropdown-menu.show').forEach(function (menu) {
                    menu.classList.remove('show');
                    const toggle = menu.parentElement?.querySelector('[data-dropdown]');
                    if (toggle) toggle.setAttribute('aria-expanded', 'false');
                });
                showWelcomePrompt();
            });
        });

        // Auto-launch when explicitly requested via ?start_tour=1 OR first visit on landing dashboard
        const params = new URLSearchParams(window.location.search);
        if (params.get('start_tour') === '1') {
            if (window.history && window.history.replaceState) {
                params.delete('start_tour');
                const cleanUrl = window.location.pathname + (params.toString() ? '?' + params.toString() : '') + window.location.hash;
                window.history.replaceState({}, '', cleanUrl);
            }
            setTimeout(showWelcomePrompt, 260);
        } else if ((currentPage === 'dashboard.php' || dashboardUrl === '') && !hasSeenTour()) {
            setTimeout(showWelcomePrompt, 420);
        }
    });
})();
