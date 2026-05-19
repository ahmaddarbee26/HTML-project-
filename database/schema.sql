CREATE DATABASE IF NOT EXISTS student_course_registration CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE student_course_registration;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS registrations;
DROP TABLE IF EXISTS completed_courses;
DROP TABLE IF EXISTS section_schedule;
DROP TABLE IF EXISTS course_sections;
DROP TABLE IF EXISTS course_prerequisites;
DROP TABLE IF EXISTS classrooms;
DROP TABLE IF EXISTS courses;
DROP TABLE IF EXISTS students;
DROP TABLE IF EXISTS admins;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE students (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_number VARCHAR(30) NOT NULL UNIQUE,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(120) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE admins (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(120) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE courses (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    course_code VARCHAR(20) NOT NULL UNIQUE,
    title VARCHAR(150) NOT NULL,
    description TEXT,
    credit_hours TINYINT UNSIGNED DEFAULT 3,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE course_prerequisites (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    course_id INT UNSIGNED NOT NULL,
    prerequisite_course_id INT UNSIGNED NOT NULL,
    UNIQUE KEY uq_course_prereq (course_id, prerequisite_course_id),
    CONSTRAINT fk_cp_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
    CONSTRAINT fk_cp_prereq FOREIGN KEY (prerequisite_course_id) REFERENCES courses(id) ON DELETE CASCADE
);

CREATE TABLE classrooms (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    building_name VARCHAR(80) NOT NULL,
    room_name VARCHAR(50) NOT NULL,
    capacity SMALLINT UNSIGNED NOT NULL,
    UNIQUE KEY uq_room (building_name, room_name)
);

CREATE TABLE course_sections (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    course_id INT UNSIGNED NOT NULL,
    classroom_id INT UNSIGNED NOT NULL,
    section_code VARCHAR(20) NOT NULL,
    capacity SMALLINT UNSIGNED NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    UNIQUE KEY uq_section_code_per_course (course_id, section_code),
    CONSTRAINT fk_section_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
    CONSTRAINT fk_section_classroom FOREIGN KEY (classroom_id) REFERENCES classrooms(id) ON DELETE RESTRICT
);

CREATE TABLE section_schedule (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    section_id INT UNSIGNED NOT NULL,
    day_of_week ENUM('Sunday','Monday','Tuesday','Wednesday','Thursday') NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    CONSTRAINT chk_time CHECK (end_time > start_time),
    CONSTRAINT fk_schedule_section FOREIGN KEY (section_id) REFERENCES course_sections(id) ON DELETE CASCADE
);

CREATE TABLE registrations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id INT UNSIGNED NOT NULL,
    section_id INT UNSIGNED NOT NULL,
    registration_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_student_section (student_id, section_id),
    CONSTRAINT fk_reg_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
    CONSTRAINT fk_reg_section FOREIGN KEY (section_id) REFERENCES course_sections(id) ON DELETE CASCADE
);

CREATE TABLE completed_courses (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id INT UNSIGNED NOT NULL,
    course_id INT UNSIGNED NOT NULL,
    completion_status ENUM('passed','failed','incomplete') NOT NULL DEFAULT 'passed',
    UNIQUE KEY uq_student_completed (student_id, course_id),
    CONSTRAINT fk_completed_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
    CONSTRAINT fk_completed_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
);

INSERT INTO admins (name, email, password)
VALUES ('System Admin', 'admin@univ.edu', '$2y$10$kYY3DaWvdAZ4ObtcdQIZ1eucTVzAAjEhpb0q2PUX/63S9BX1lGe3y');

INSERT INTO students (student_number, name, email, password)
VALUES
('2024001', 'Ahmad Khaled', 'ahmad@std.univ.edu', '$2y$10$oBUWW7hVSc5VbLeCD/iusuetRl3JSmXOMpyk.jCeKpneaqDUpYNW6'),
('2024002', 'Lina Salem', 'lina@std.univ.edu', '$2y$10$oBUWW7hVSc5VbLeCD/iusuetRl3JSmXOMpyk.jCeKpneaqDUpYNW6');

INSERT INTO courses (course_code, title, description, credit_hours)
VALUES
('CS101', 'Introduction to Programming', 'Programming fundamentals using structured problem solving.', 3),
('CS102', 'Data Structures', 'Linear and non-linear data structures and complexity basics.', 3),
('CS201', 'Database Systems', 'Relational models, SQL, and basic schema design.', 3),
('CS220', 'Web Development', 'Front-end and server-side web application development.', 3);

INSERT INTO course_prerequisites (course_id, prerequisite_course_id)
SELECT c2.id, c1.id
FROM courses c1, courses c2
WHERE c1.course_code = 'CS101' AND c2.course_code = 'CS102';

INSERT INTO course_prerequisites (course_id, prerequisite_course_id)
SELECT c2.id, c1.id
FROM courses c1, courses c2
WHERE c1.course_code = 'CS102' AND c2.course_code = 'CS201';

INSERT INTO course_prerequisites (course_id, prerequisite_course_id)
SELECT c2.id, c1.id
FROM courses c1, courses c2
WHERE c1.course_code = 'CS101' AND c2.course_code = 'CS220';

INSERT INTO classrooms (building_name, room_name, capacity)
VALUES
('Engineering Building', 'E-201', 35),
('Engineering Building', 'E-305', 40),
('IT Center', 'IT-110', 30),
('Science Hall', 'S-015', 45);

INSERT INTO course_sections (course_id, classroom_id, section_code, capacity)
SELECT c.id, r.id, 'A', 30 FROM courses c, classrooms r WHERE c.course_code = 'CS101' AND r.room_name = 'E-201';
INSERT INTO course_sections (course_id, classroom_id, section_code, capacity)
SELECT c.id, r.id, 'B', 35 FROM courses c, classrooms r WHERE c.course_code = 'CS101' AND r.room_name = 'E-305';
INSERT INTO course_sections (course_id, classroom_id, section_code, capacity)
SELECT c.id, r.id, 'A', 28 FROM courses c, classrooms r WHERE c.course_code = 'CS102' AND r.room_name = 'IT-110';
INSERT INTO course_sections (course_id, classroom_id, section_code, capacity)
SELECT c.id, r.id, 'A', 40 FROM courses c, classrooms r WHERE c.course_code = 'CS201' AND r.room_name = 'S-015';
INSERT INTO course_sections (course_id, classroom_id, section_code, capacity)
SELECT c.id, r.id, 'A', 35 FROM courses c, classrooms r WHERE c.course_code = 'CS220' AND r.room_name = 'E-305';

INSERT INTO section_schedule (section_id, day_of_week, start_time, end_time)
SELECT s.id, 'Sunday', '09:00:00', '10:30:00' FROM course_sections s JOIN courses c ON c.id = s.course_id WHERE c.course_code = 'CS101' AND s.section_code = 'A';
INSERT INTO section_schedule (section_id, day_of_week, start_time, end_time)
SELECT s.id, 'Tuesday', '09:00:00', '10:30:00' FROM course_sections s JOIN courses c ON c.id = s.course_id WHERE c.course_code = 'CS101' AND s.section_code = 'A';

INSERT INTO section_schedule (section_id, day_of_week, start_time, end_time)
SELECT s.id, 'Monday', '11:00:00', '12:30:00' FROM course_sections s JOIN courses c ON c.id = s.course_id WHERE c.course_code = 'CS101' AND s.section_code = 'B';
INSERT INTO section_schedule (section_id, day_of_week, start_time, end_time)
SELECT s.id, 'Wednesday', '11:00:00', '12:30:00' FROM course_sections s JOIN courses c ON c.id = s.course_id WHERE c.course_code = 'CS101' AND s.section_code = 'B';

INSERT INTO section_schedule (section_id, day_of_week, start_time, end_time)
SELECT s.id, 'Sunday', '10:45:00', '12:15:00' FROM course_sections s JOIN courses c ON c.id = s.course_id WHERE c.course_code = 'CS102' AND s.section_code = 'A';
INSERT INTO section_schedule (section_id, day_of_week, start_time, end_time)
SELECT s.id, 'Tuesday', '10:45:00', '12:15:00' FROM course_sections s JOIN courses c ON c.id = s.course_id WHERE c.course_code = 'CS102' AND s.section_code = 'A';

INSERT INTO section_schedule (section_id, day_of_week, start_time, end_time)
SELECT s.id, 'Monday', '09:00:00', '10:30:00' FROM course_sections s JOIN courses c ON c.id = s.course_id WHERE c.course_code = 'CS201' AND s.section_code = 'A';
INSERT INTO section_schedule (section_id, day_of_week, start_time, end_time)
SELECT s.id, 'Wednesday', '09:00:00', '10:30:00' FROM course_sections s JOIN courses c ON c.id = s.course_id WHERE c.course_code = 'CS201' AND s.section_code = 'A';

INSERT INTO section_schedule (section_id, day_of_week, start_time, end_time)
SELECT s.id, 'Thursday', '12:00:00', '14:00:00' FROM course_sections s JOIN courses c ON c.id = s.course_id WHERE c.course_code = 'CS220' AND s.section_code = 'A';

INSERT INTO completed_courses (student_id, course_id, completion_status)
SELECT st.id, c.id, 'passed' FROM students st, courses c WHERE st.student_number = '2024001' AND c.course_code = 'CS101';
