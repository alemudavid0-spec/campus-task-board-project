-- ============================================================================
-- Micro-Internship & Campus Task Board — Wachemo University
-- SEng3132 Internet Programming · Database schema + demo data
-- Import through phpMyAdmin (WAMP / XAMPP) or: mysql -u root < schema.sql
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '+03:00';

CREATE DATABASE IF NOT EXISTS campus_task_board
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE campus_task_board;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS notifications;
DROP TABLE IF EXISTS disputes;
DROP TABLE IF EXISTS reviews;
DROP TABLE IF EXISTS applications;
DROP TABLE IF EXISTS tasks;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

-- ----------------------------------------------------------------------------
-- users
-- ----------------------------------------------------------------------------
CREATE TABLE users (
    user_id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    full_name         VARCHAR(120) NOT NULL,
    email             VARCHAR(160) NOT NULL,
    password          VARCHAR(255) NOT NULL,
    role              ENUM('student','provider','admin') NOT NULL DEFAULT 'student',
    student_id_num    VARCHAR(60)  NULL,
    department        VARCHAR(120) NULL,
    block_number      VARCHAR(120) NULL,
    organization_name VARCHAR(160) NULL,
    provider_type     ENUM('University Department','Student Club','Local Business') NULL,
    city              VARCHAR(100) NULL DEFAULT 'Hossana',
    kebele            VARCHAR(180) NULL,
    phone             VARCHAR(30)  NULL,
    skills            VARCHAR(500) NULL,
    account_status    ENUM('pending','active','suspended') NOT NULL DEFAULT 'active',
    is_verified       TINYINT(1) NOT NULL DEFAULT 0,
    created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    UNIQUE KEY uq_users_email (email),
    UNIQUE KEY uq_users_student_id_num (student_id_num),
    KEY idx_users_role_status (role, account_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- tasks  (soft-delete through is_archived; historical work is never destroyed)
-- ----------------------------------------------------------------------------
CREATE TABLE tasks (
    task_id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
    provider_id    INT UNSIGNED NOT NULL,
    title          VARCHAR(160) NOT NULL,
    description    TEXT NOT NULL,
    category       ENUM('Web/IT','Design','Research','Admin') NOT NULL,
    reward_amount  DECIMAL(12,2) NOT NULL,
    deadline       DATE NOT NULL,
    status         ENUM('open','in_progress','completed','closed') NOT NULL DEFAULT 'open',
    is_archived    TINYINT(1) NOT NULL DEFAULT 0,
    archived_at    DATETIME NULL,
    created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (task_id),
    KEY idx_tasks_provider (provider_id),
    KEY idx_tasks_board (status, is_archived, deadline),
    CONSTRAINT fk_tasks_provider FOREIGN KEY (provider_id) REFERENCES users (user_id) ON DELETE CASCADE,
    CONSTRAINT chk_tasks_reward CHECK (reward_amount >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- applications
-- ----------------------------------------------------------------------------
CREATE TABLE applications (
    application_id  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    task_id         INT UNSIGNED NOT NULL,
    student_id      INT UNSIGNED NOT NULL,
    pitch_note      TEXT NOT NULL,
    submission_link VARCHAR(500) NULL,
    submission_file VARCHAR(255) NULL,
    submission_note TEXT NULL,
    status          ENUM('pending','accepted','rejected','submitted','approved') NOT NULL DEFAULT 'pending',
    applied_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (application_id),
    UNIQUE KEY uq_task_student (task_id, student_id),
    KEY idx_applications_student (student_id, status),
    CONSTRAINT fk_applications_task FOREIGN KEY (task_id) REFERENCES tasks (task_id) ON DELETE CASCADE,
    CONSTRAINT fk_applications_student FOREIGN KEY (student_id) REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- reviews
-- ----------------------------------------------------------------------------
CREATE TABLE reviews (
    review_id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
    application_id  INT UNSIGNED NOT NULL,
    rating          TINYINT UNSIGNED NOT NULL,
    feedback        TEXT NOT NULL,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (review_id),
    UNIQUE KEY uq_reviews_application (application_id),
    CONSTRAINT fk_reviews_application FOREIGN KEY (application_id) REFERENCES applications (application_id) ON DELETE CASCADE,
    CONSTRAINT chk_reviews_rating CHECK (rating BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- disputes (student / provider complaints moderated by Admin)
-- ----------------------------------------------------------------------------
CREATE TABLE disputes (
    dispute_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
    task_id         INT UNSIGNED NOT NULL,
    application_id  INT UNSIGNED NULL,
    reporter_id     INT UNSIGNED NOT NULL,
    subject         VARCHAR(160) NOT NULL,
    message         TEXT NOT NULL,
    status          ENUM('open','resolved','dismissed') NOT NULL DEFAULT 'open',
    admin_response  TEXT NULL,
    resolved_by     INT UNSIGNED NULL,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolved_at     DATETIME NULL,
    PRIMARY KEY (dispute_id),
    KEY idx_disputes_status (status, created_at),
    CONSTRAINT fk_disputes_task FOREIGN KEY (task_id) REFERENCES tasks (task_id) ON DELETE CASCADE,
    CONSTRAINT fk_disputes_application FOREIGN KEY (application_id) REFERENCES applications (application_id) ON DELETE SET NULL,
    CONSTRAINT fk_disputes_reporter FOREIGN KEY (reporter_id) REFERENCES users (user_id) ON DELETE CASCADE,
    CONSTRAINT fk_disputes_resolver FOREIGN KEY (resolved_by) REFERENCES users (user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- notifications (in-app bell + sidebar pill counters)
-- ----------------------------------------------------------------------------
CREATE TABLE notifications (
    notification_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id         INT UNSIGNED NOT NULL,
    title           VARCHAR(160) NOT NULL,
    message         VARCHAR(500) NOT NULL,
    link            VARCHAR(255) NULL,
    is_read         TINYINT(1) NOT NULL DEFAULT 0,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (notification_id),
    KEY idx_notifications_user (user_id, is_read, created_at),
    CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- DEMO DATA
-- Password for provider@campus.edu, hanna@campus.edu, dawit@campus.edu and
-- club@hossana.org: 123456
-- Password for admin@wcu.edu.et: admin123
-- ============================================================================

INSERT INTO users
    (user_id, full_name, email, password, role, student_id_num, department, block_number,
     organization_name, provider_type, city, kebele, phone, skills, account_status, is_verified, created_at)
VALUES
    (1, 'Selam Bekele', 'provider@campus.edu',
     '$2y$10$QFS4/PBhSUw9F014RPVrQ.r0UmPQuvyMfVTcWWE1aZ2c5Be5PAsHG', 'provider',
     NULL, NULL, NULL,
     'Campus Innovation & Partnerships Office', 'University Department', 'Hossana',
     'Sech Duna Kebele, Near WCU Main Gate', '+251911000001', NULL, 'active', 1, DATE_SUB(NOW(), INTERVAL 60 DAY)),

    (2, 'Hanna Tesfaye', 'hanna@campus.edu',
     '$2y$10$QFS4/PBhSUw9F014RPVrQ.r0UmPQuvyMfVTcWWE1aZ2c5Be5PAsHG', 'student',
     'WCU/140234/15', 'Software Engineering', 'Block 12, Room 204',
     NULL, NULL, 'Hossana', NULL, NULL, 'PHP, JavaScript, UI/UX, Technical Writing', 'active', 1, DATE_SUB(NOW(), INTERVAL 45 DAY)),

    (3, 'Dawit Mekonnen', 'dawit@campus.edu',
     '$2y$10$QFS4/PBhSUw9F014RPVrQ.r0UmPQuvyMfVTcWWE1aZ2c5Be5PAsHG', 'student',
     'WCU/140567/15', 'Information Systems', 'Block 9, Room 112',
     NULL, NULL, 'Hossana', NULL, NULL, 'Data Analysis, Research, HTML/CSS, Spreadsheets', 'active', 1, DATE_SUB(NOW(), INTERVAL 30 DAY)),

    (4, 'Bereket Tadesse', 'admin@wcu.edu.et',
     '$2y$10$uUoJg7vZQ.h7rjnEaANt9uV16uwh0dkPbQo0FRD/DItv2q2eNxj42', 'admin',
     NULL, 'Software Engineering', NULL,
     NULL, NULL, 'Hossana', NULL, NULL, NULL, 'active', 1, DATE_SUB(NOW(), INTERVAL 90 DAY)),

    (5, 'Meron Alemu', 'club@hossana.org',
     '$2y$10$QFS4/PBhSUw9F014RPVrQ.r0UmPQuvyMfVTcWWE1aZ2c5Be5PAsHG', 'provider',
     NULL, NULL, NULL,
     'Hossana Youth Tech Club', 'Student Club', 'Hossana',
     'Bobicho, Near Hossana Bus Station', '+251922000002', NULL, 'pending', 0, DATE_SUB(NOW(), INTERVAL 2 DAY));

-- ----------------------------------------------------------------------------
-- tasks
-- ----------------------------------------------------------------------------
INSERT INTO tasks
    (task_id, provider_id, title, description, category, reward_amount, deadline, status, is_archived, archived_at, created_at)
VALUES
    (1, 1, 'Build a Responsive Landing Page for the Innovation Hub',
     'Create a clean, mobile-friendly one-page website for the Wachemo University Innovation Hub. The page should introduce the hub, list upcoming programmes, and include a contact section. Deliver a public GitHub repository link with your HTML, CSS and JavaScript, plus a live demo link if possible.',
     'Web/IT', 1800.00, DATE_ADD(CURDATE(), INTERVAL 10 DAY), 'open', 0, NULL, DATE_SUB(NOW(), INTERVAL 5 DAY)),

    (2, 1, 'Design a Social Media Kit for Entrepreneurship Week',
     'Design a cohesive set of six social media templates (square posts and story formats) for the Student Entrepreneurship Week. Use the university colours and include space for session titles and dates. Deliver an editable Canva or Figma link with view access, plus exported PNG previews.',
     'Design', 1500.00, DATE_ADD(CURDATE(), INTERVAL 7 DAY), 'open', 0, NULL, DATE_SUB(NOW(), INTERVAL 4 DAY)),

    (3, 1, 'Compile a Literature Review on AI Tools for Student Productivity',
     'Prepare a short, well-structured literature review (about 1,200 words) on how university students use AI tools for studying and note-taking. Cite at least eight credible sources in a consistent style and include a short summary table of the main benefits and risks. Deliver a Google Docs or PDF link.',
     'Research', 2000.00, DATE_ADD(CURDATE(), INTERVAL 14 DAY), 'open', 0, NULL, DATE_SUB(NOW(), INTERVAL 3 DAY)),

    (4, 1, 'Organise Speaker Schedule for Tech Career Week',
     'Help us coordinate the speaker schedule for our four-day Tech Career Week. You will collect availability from eight speakers, build a conflict-free timetable in Google Sheets, and prepare a one-page briefing note for each session. Deliver the shared spreadsheet link and the briefing document.',
     'Admin', 1200.00, DATE_ADD(CURDATE(), INTERVAL 9 DAY), 'open', 0, NULL, DATE_SUB(NOW(), INTERVAL 3 DAY)),

    (5, 1, 'Fix Accessibility Issues on the Library Website',
     'Review our small library information website and fix basic accessibility problems: missing image alt text, low colour contrast, form labels, heading order, and keyboard focus styles. Deliver a GitHub pull request link and a short before/after checklist describing each fix.',
     'Web/IT', 1400.00, DATE_ADD(CURDATE(), INTERVAL 16 DAY), 'open', 0, NULL, DATE_SUB(NOW(), INTERVAL 2 DAY)),

    (6, 1, 'Collect Student Feedback on Campus Wi-Fi Coverage',
     'Run a short survey of 30 students across the main library, Block 12 and the student lounge about Wi-Fi reliability. Summarise the findings in a two-page report with three charts and practical recommendations. Deliver a Google Docs or PDF link and the raw anonymous responses.',
     'Research', 900.00, DATE_ADD(CURDATE(), INTERVAL 12 DAY), 'open', 0, NULL, DATE_SUB(NOW(), INTERVAL 2 DAY)),

    (7, 1, 'Create a Welcome Banner for Hossana Campus Open Day',
     'Design a print-ready welcome banner (3 m by 1.5 m) and a matching digital version for the Hossana Campus Open Day. Include the Wachemo University name, the event date and a welcoming message. Deliver editable source files and PDF/PNG exports.',
     'Design', 1100.00, DATE_ADD(CURDATE(), INTERVAL 6 DAY), 'open', 0, NULL, DATE_SUB(NOW(), INTERVAL 1 DAY)),

    (8, 1, 'Digitise the Student Club Membership Form',
     'Convert the paper membership form for campus clubs into a clean online form using Google Forms or a simple HTML form, then organise the first 40 responses in a tidy spreadsheet. Deliver the form link and the spreadsheet with clear column headers and a summary tab.',
     'Admin', 800.00, DATE_ADD(CURDATE(), INTERVAL 15 DAY), 'open', 0, NULL, DATE_SUB(NOW(), INTERVAL 1 DAY)),

    (9, 1, 'Build an Event Countdown Page for the Tech Club',
     'Build a small, responsive countdown page for the Hossana Youth Tech Club meet-up. It should show the event name, date, venue and a working countdown timer. Deliver a GitHub link with the HTML, CSS and JavaScript files.',
     'Web/IT', 1000.00, DATE_ADD(CURDATE(), INTERVAL 8 DAY), 'in_progress', 0, NULL, DATE_SUB(NOW(), INTERVAL 8 DAY)),

    (10, 1, 'Design a Digital Photo Archive for the Software Engineering Department',
     'Organise the department''s collection of event photographs into a clean, labelled digital archive. Create a folder structure, rename images consistently, add captions and prepare a short guide so staff can keep it updated. Deliver the shared drive link and the guide.',
     'Design', 1500.00, DATE_SUB(CURDATE(), INTERVAL 5 DAY), 'completed', 0, NULL, DATE_SUB(NOW(), INTERVAL 28 DAY)),

    (11, 1, 'Map Local Businesses Near Hossana Campus',
     'This older research task was closed and archived after the semester ended. It is kept here so historical records and student portfolios are never lost when providers tidy their dashboards.',
     'Research', 1300.00, DATE_SUB(CURDATE(), INTERVAL 12 DAY), 'closed', 1, DATE_SUB(NOW(), INTERVAL 10 DAY), DATE_SUB(NOW(), INTERVAL 40 DAY));

-- ----------------------------------------------------------------------------
-- applications
-- ----------------------------------------------------------------------------
INSERT INTO applications
    (application_id, task_id, student_id, pitch_note, submission_link, submission_file, submission_note, status, applied_at)
VALUES
    (1, 10, 2,
     'I am a Software Engineering student with strong organisation skills and experience curating event photos for our class association. I will set up a clear folder structure, rename every photo consistently and write a short maintenance guide for the department.',
     'https://github.com/campus-demo/se-photo-archive', NULL, NULL, 'approved', DATE_SUB(NOW(), INTERVAL 24 DAY)),

    (2, 1, 3,
     'I have built three responsive websites with HTML, CSS and JavaScript, including a student club landing page. I will deliver a clean semantic page with a mobile-first layout and a short README so your team can update the content easily.',
     NULL, NULL, NULL, 'pending', DATE_SUB(NOW(), INTERVAL 1 DAY)),

    (3, 1, 2,
     'I enjoy turning requirements into clean, accessible interfaces. I can build the landing page with responsive sections, fast loading and clear calls to action, and I will share the GitHub repository with a live demo link.',
     NULL, NULL, NULL, 'pending', DATE_SUB(NOW(), INTERVAL 1 DAY)),

    (4, 2, 3,
     'I have designed social media packs for two student events using Canva and Figma. I will keep the templates consistent with the university colours and deliver editable files plus ready-to-post PNG previews.',
     NULL, NULL, NULL, 'pending', DATE_SUB(NOW(), INTERVAL 20 HOUR)),

    (5, 9, 2,
     'I can build the countdown page in a few days using semantic HTML, CSS and vanilla JavaScript. I will make sure the timer works on mobile browsers and include clear instructions for changing the event date.',
     NULL, NULL, NULL, 'accepted', DATE_SUB(NOW(), INTERVAL 1 DAY)),

    (6, 4, 3,
     'I am well organised and already use Google Sheets for class schedules. I can contact the speakers, resolve time conflicts and prepare concise briefing notes for each session.',
     NULL, NULL, NULL, 'pending', DATE_SUB(NOW(), INTERVAL 6 HOUR));

-- ----------------------------------------------------------------------------
-- reviews
-- ----------------------------------------------------------------------------
INSERT INTO reviews (review_id, application_id, rating, feedback, created_at)
VALUES
    (1, 1, 5,
     'Hanna turned our scattered event photos into a clean, well-organised digital archive. The gallery is easy to browse, every section was labelled thoughtfully, and she communicated clearly throughout the project. Excellent work and on-time delivery!',
     DATE_SUB(NOW(), INTERVAL 18 DAY));

-- ----------------------------------------------------------------------------
-- disputes
-- ----------------------------------------------------------------------------
INSERT INTO disputes
    (dispute_id, task_id, application_id, reporter_id, subject, message, status, admin_response, resolved_by, created_at, resolved_at)
VALUES
    (1, 2, 4, 3,
     'Clarification needed on submission format',
     'The task asks for an editable Canva or Figma link, but some of my exported previews are too large for the provider dashboard message. Could the deliverable requirements be clarified for all applicants?',
     'open', NULL, NULL, DATE_SUB(NOW(), INTERVAL 5 HOUR), NULL);

-- ----------------------------------------------------------------------------
-- notifications
-- ----------------------------------------------------------------------------
INSERT INTO notifications (user_id, title, message, link, is_read, created_at)
VALUES
    (1, 'New applicant', 'Dawit Mekonnen applied for "Build a Responsive Landing Page for the Innovation Hub".', 'provider/dashboard.php#task-1', 0, DATE_SUB(NOW(), INTERVAL 1 DAY)),
    (1, 'New applicant', 'Hanna Tesfaye applied for "Build a Responsive Landing Page for the Innovation Hub".', 'provider/dashboard.php#task-1', 0, DATE_SUB(NOW(), INTERVAL 1 DAY)),
    (2, 'Application accepted', 'Your pitch for "Build an Event Countdown Page for the Tech Club" was accepted. Submit your work link from the dashboard.', 'student/dashboard.php#application-5', 0, DATE_SUB(NOW(), INTERVAL 1 DAY)),
    (2, 'Work approved', 'Your photo archive task was approved with a 5-star review and now appears on your portfolio.', 'portfolio.php', 1, DATE_SUB(NOW(), INTERVAL 18 DAY)),
    (3, 'Application received', 'Your pitch for "Design a Social Media Kit for Entrepreneurship Week" is waiting for provider review.', 'student/dashboard.php#application-4', 1, DATE_SUB(NOW(), INTERVAL 20 HOUR)),
    (4, 'Provider awaiting approval', 'Hossana Youth Tech Club registered as a Student Club provider and needs verification.', 'admin/users.php?role=provider', 0, DATE_SUB(NOW(), INTERVAL 2 DAY)),
    (4, 'New dispute opened', 'Dawit Mekonnen reported an issue on "Design a Social Media Kit for Entrepreneurship Week".', 'admin/disputes.php', 0, DATE_SUB(NOW(), INTERVAL 5 HOUR));
