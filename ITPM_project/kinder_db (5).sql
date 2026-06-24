-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: May 12, 2026 at 07:17 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `kinder_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `audit_logs`
--

CREATE TABLE `audit_logs` (
  `log_id` int(11) NOT NULL,
  `student_id` int(11) DEFAULT NULL,
  `login_time` datetime NOT NULL DEFAULT current_timestamp(),
  `logout_time` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `audit_logs`
--

INSERT INTO `audit_logs` (`log_id`, `student_id`, `login_time`, `logout_time`) VALUES
(0, 1, '2026-03-30 03:08:34', '2026-03-30 09:08:34'),
(1, 1, '2026-03-19 09:29:53', '2026-03-19 09:30:26'),
(2, 1, '2026-03-19 09:31:09', '2026-03-19 10:14:49'),
(3, 1, '2026-03-19 10:18:30', '2026-03-19 17:18:30'),
(4, 1, '2026-03-19 13:52:26', '2026-03-19 20:52:26'),
(5, 1, '2026-03-20 10:35:18', '2026-03-20 17:35:18'),
(6, 1, '2026-03-29 05:19:39', '2026-03-29 11:19:39'),
(7, 1, '2026-03-29 08:05:08', '2026-03-29 14:05:08'),
(8, 1, '2026-03-30 03:53:39', '2026-03-30 09:53:39'),
(9, 1, '2026-03-30 04:39:05', '2026-03-30 10:39:05'),
(10, 1, '2026-03-30 07:46:43', '2026-03-30 13:46:43'),
(11, 1, '2026-03-31 08:50:24', '2026-03-31 14:50:24'),
(12, 1, '2026-04-01 01:28:07', '2026-04-01 07:28:07'),
(13, 1, '2026-04-02 02:08:59', '2026-04-02 08:08:59'),
(14, 1, '2026-04-02 03:46:59', '2026-04-02 09:46:59'),
(15, 1, '2026-04-02 17:29:10', '2026-04-02 23:29:10'),
(16, 1, '2026-04-03 03:17:36', '2026-04-03 09:17:36'),
(17, 8, '2026-04-03 12:20:57', '2026-04-03 18:20:57'),
(18, 1, '2026-04-10 04:45:47', '2026-04-10 10:45:47'),
(19, 1, '2026-04-11 13:47:57', '2026-04-11 19:47:57'),
(20, 1, '2026-04-12 06:52:12', '2026-04-12 12:52:12'),
(21, 1, '2026-04-12 13:56:32', '2026-04-12 19:56:32'),
(22, 1, '2026-04-12 14:52:48', '2026-04-12 20:52:48'),
(23, 1, '2026-04-13 04:57:05', '2026-04-13 10:57:05'),
(24, 1, '2026-04-13 08:53:16', '2026-04-13 14:53:16'),
(25, 1, '2026-04-13 09:05:27', '2026-04-13 15:05:27'),
(26, 1, '2026-04-13 12:24:04', '2026-04-13 18:24:04'),
(27, 1, '2026-04-13 14:08:44', '2026-04-13 20:08:44'),
(28, 1, '2026-04-14 02:21:41', '2026-04-14 08:21:41'),
(29, 1, '2026-04-16 02:18:16', '2026-04-16 08:18:16'),
(30, 1, '2026-04-16 02:49:40', '2026-04-16 08:49:40'),
(31, 1, '2026-04-16 03:10:28', '2026-04-16 09:10:28'),
(32, 1, '2026-04-16 09:23:03', '2026-04-16 15:23:03'),
(33, 1, '2026-04-16 13:56:28', '2026-04-16 19:56:28'),
(34, 1, '2026-04-17 02:27:44', '2026-04-17 08:27:44'),
(35, 1, '2026-04-17 06:49:47', '2026-04-17 12:49:47'),
(36, 14, '2026-04-17 08:14:38', '2026-04-17 14:14:38'),
(37, 14, '2026-04-20 13:47:54', '2026-04-20 19:47:54'),
(38, 13, '2026-04-20 16:28:03', '2026-04-20 22:28:03'),
(0, 1, '2026-04-28 08:30:37', '2026-04-28 14:30:37'),
(0, 1, '2026-04-28 09:34:22', '2026-04-28 15:34:22'),
(0, 1, '2026-04-29 09:09:37', '2026-04-29 15:09:37');

-- --------------------------------------------------------

--
-- Table structure for table `audit_logs_table`
--

CREATE TABLE `audit_logs_table` (
  `log_id` int(10) UNSIGNED NOT NULL,
  `teacher_id` int(10) UNSIGNED NOT NULL,
  `teacher_fullname` varchar(150) NOT NULL,
  `action` enum('login','logout','truncate_students') NOT NULL,
  `action_detail` varchar(255) DEFAULT NULL COMMENT 'Extra context, e.g. tables truncated',
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Tracks teacher login, logout, and student-data reset events';

--
-- Dumping data for table `audit_logs_table`
--

INSERT INTO `audit_logs_table` (`log_id`, `teacher_id`, `teacher_fullname`, `action`, `action_detail`, `created_at`) VALUES
(1, 1, 'John Paul Pontejo', 'logout', 'Teacher logged out', '2026-04-28 13:59:34'),
(2, 1, 'John Paul Pontejo', 'login', 'Teacher logged in', '2026-04-28 14:00:00'),
(3, 1, 'John Paul Pontejo', 'truncate_students', 'Truncated tables: final_exam_result, students, students_badge_table, student_activity_progress, student_progress', '2026-04-28 14:01:01'),
(4, 1, 'John Paul Pontejo', 'logout', 'Teacher logged out', '2026-04-28 14:20:41');

-- --------------------------------------------------------

--
-- Table structure for table `categories`
--

CREATE TABLE `categories` (
  `category_id` int(11) NOT NULL,
  `category_name` varchar(100) NOT NULL,
  `category_code` varchar(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `final_exam_result`
--

CREATE TABLE `final_exam_result` (
  `exam_id` int(11) NOT NULL,
  `lesson_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `score` int(11) NOT NULL,
  `date_time_completed` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `lessons`
--

CREATE TABLE `lessons` (
  `lesson_id` int(11) NOT NULL,
  `lesson_name` varchar(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `lessons`
--

INSERT INTO `lessons` (`lesson_id`, `lesson_name`) VALUES
(1, 'letters'),
(2, 'shapes'),
(3, 'animals'),
(4, 'colors'),
(5, 'numbers'),
(6, 'heroes'),
(7, 'body'),
(8, 'motorskills');

-- --------------------------------------------------------

--
-- Table structure for table `password_resets`
--

CREATE TABLE `password_resets` (
  `id` int(11) NOT NULL,
  `email` varchar(255) NOT NULL,
  `token` varchar(255) NOT NULL,
  `expires_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `password_resets`
--

INSERT INTO `password_resets` (`id`, `email`, `token`, `expires_at`) VALUES
(1, '23-75278@g.batstate-u.edu.ph', '0f24aa83e8a429825f5509a243d141b0f45d63ab32bedcd7ff2cf9fa56eccdf6', '2026-03-17 06:49:02'),
(14, 'pontejo.johnpaul.s@gmail.com', '8420d037814d11335f86548156257a3046402041caf3175056127a751d549862', '2026-03-20 17:17:40');

-- --------------------------------------------------------

--
-- Table structure for table `password_resets_teacher`
--

CREATE TABLE `password_resets_teacher` (
  `id` int(11) NOT NULL,
  `email` varchar(255) NOT NULL,
  `token` varchar(255) NOT NULL,
  `expires_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `quizzes`
--

CREATE TABLE `quizzes` (
  `quizzes_id` int(11) NOT NULL,
  `lesson_id` int(11) NOT NULL,
  `quizzes_name` varchar(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `quizzes`
--

INSERT INTO `quizzes` (`quizzes_id`, `lesson_id`, `quizzes_name`) VALUES
(1, 1, 'letter_matching'),
(2, 1, 'spot_the_letter'),
(3, 1, 'fill_in_the_letter'),
(4, 1, 'letter_tracing'),
(5, 2, 'shape_matching'),
(6, 2, 'spot_the_shape'),
(7, 2, 'shape_sorting'),
(8, 2, 'count_the_sides'),
(9, 3, 'animal_name_match'),
(10, 3, 'spot_the_animal'),
(11, 3, 'animal_sorting'),
(12, 3, 'animal_quiz'),
(13, 4, 'color_match'),
(14, 4, 'spot_the_color'),
(15, 4, 'color_mixing_quiz'),
(16, 4, 'color_hunt_quiz'),
(17, 5, 'number_recognition'),
(18, 5, 'counting_quiz'),
(19, 5, 'number_order'),
(20, 5, 'odd_or_even'),
(21, 6, 'hero_match'),
(22, 6, 'who_am_i'),
(23, 6, 'fill_in_blank'),
(24, 6, 'hero_trivia'),
(25, 7, 'body_part_match'),
(26, 7, 'point_it_out'),
(27, 7, 'body_part_sorting'),
(28, 7, 'simon_says'),
(29, 8, 'handwashing_steps'),
(30, 8, 'hygiene_match'),
(31, 8, 'daily_routine'),
(32, 8, 'body_care_quiz');

-- --------------------------------------------------------

--
-- Table structure for table `sections`
--

CREATE TABLE `sections` (
  `section_id` int(11) NOT NULL,
  `section_name` varchar(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `students`
--

CREATE TABLE `students` (
  `student_id` int(11) NOT NULL,
  `section_id` int(11) NOT NULL,
  `student_uname` varchar(100) NOT NULL,
  `student_email` varchar(100) NOT NULL,
  `student_password` varchar(255) NOT NULL,
  `student_fname` varchar(100) NOT NULL,
  `student_mname` varchar(100) NOT NULL,
  `student_lname` varchar(100) NOT NULL,
  `student_age` int(11) NOT NULL,
  `student_sex` varchar(100) NOT NULL,
  `parent_number` varchar(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `students`
--

INSERT INTO `students` (`student_id`, `section_id`, `student_uname`, `student_email`, `student_password`, `student_fname`, `student_mname`, `student_lname`, `student_age`, `student_sex`, `parent_number`) VALUES
(1, 1, 'johnpaul_pontejo', '23-72109@g.batstate-u.edu.ph', '$2y$10$6Xn50PBYqPdp84M4NJWr/eT9fo.CqrnRvlOMQfmY3siqgzSN3qGpO', 'John Paul', 'Sobremonte', 'Pontejo', 7, 'Male', '098765432');

-- --------------------------------------------------------

--
-- Table structure for table `students_badge_table`
--

CREATE TABLE `students_badge_table` (
  `badge_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `badge_name` varchar(100) NOT NULL,
  `date_completed` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `student_activity_progress`
--

CREATE TABLE `student_activity_progress` (
  `quizzes_progress_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `quizzes_id` int(11) NOT NULL,
  `status` enum('not_started','in_progress','completed') DEFAULT 'not_started',
  `score` int(11) DEFAULT 0,
  `attempts` int(11) DEFAULT 0,
  `last_checkpoint` int(11) DEFAULT 0,
  `completed_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `student_activity_progress`
--

INSERT INTO `student_activity_progress` (`quizzes_progress_id`, `student_id`, `quizzes_id`, `status`, `score`, `attempts`, `last_checkpoint`, `completed_at`, `updated_at`) VALUES
(1, 1, 9, 'in_progress', 0, 1, 0, NULL, '2026-04-28 15:34:27'),
(2, 1, 5, 'completed', 100, 1, 0, '2026-04-29 15:10:58', '2026-04-29 15:10:58'),
(4, 1, 6, 'completed', 90, 1, 0, '2026-04-29 15:11:31', '2026-04-29 15:11:31'),
(6, 1, 7, 'completed', 100, 1, 0, '2026-04-29 15:12:04', '2026-04-29 15:12:04'),
(8, 1, 8, 'completed', 90, 1, 0, '2026-04-29 15:12:42', '2026-04-29 15:12:42');

-- --------------------------------------------------------

--
-- Table structure for table `student_progress`
--

CREATE TABLE `student_progress` (
  `progress_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `lesson_id` int(11) NOT NULL,
  `completed` int(11) DEFAULT 0,
  `total` int(11) DEFAULT 4,
  `percent` int(11) DEFAULT 0,
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `student_progress`
--

INSERT INTO `student_progress` (`progress_id`, `student_id`, `lesson_id`, `completed`, `total`, `percent`, `updated_at`) VALUES
(1, 1, 3, 0, 4, 0, '2026-04-28 15:34:27'),
(2, 1, 2, 0, 4, 0, '2026-04-29 15:10:01'),
(3, 1, 2, 1, 4, 25, '2026-04-29 15:10:58'),
(4, 1, 2, 1, 4, 25, '2026-04-29 15:11:00'),
(5, 1, 2, 2, 4, 50, '2026-04-29 15:11:31'),
(6, 1, 2, 2, 4, 50, '2026-04-29 15:11:34'),
(7, 1, 2, 3, 4, 75, '2026-04-29 15:12:04'),
(8, 1, 2, 3, 4, 75, '2026-04-29 15:12:05'),
(9, 1, 2, 4, 4, 100, '2026-04-29 15:12:42');

-- --------------------------------------------------------

--
-- Table structure for table `table`
--

CREATE TABLE `table` (
  `student_id` int(11) DEFAULT NULL,
  `student_email` varchar(255) NOT NULL,
  `student_password` varchar(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `teacher`
--

CREATE TABLE `teacher` (
  `teacher_id` int(11) NOT NULL,
  `teacher_uname` varchar(100) NOT NULL,
  `teacher_email` varchar(100) NOT NULL,
  `teacher_password` varchar(255) NOT NULL,
  `teacher_fname` varchar(100) NOT NULL,
  `teacher_mname` varchar(100) NOT NULL,
  `teacher_lname` varchar(100) NOT NULL,
  `teacher_number` varchar(50) NOT NULL,
  `teacher_age` int(11) NOT NULL,
  `teacher_sex` varchar(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `teacher`
--

INSERT INTO `teacher` (`teacher_id`, `teacher_uname`, `teacher_email`, `teacher_password`, `teacher_fname`, `teacher_mname`, `teacher_lname`, `teacher_number`, `teacher_age`, `teacher_sex`) VALUES
(1, 'teacher1', 'pontejo.johnpaul.s@gmail.com', '$2y$10$Eob6HvvQ8UVUvpyM/LBVNuCOqDXP.3qc.99QVAoHdAK41.OnnL6/S', 'John Paul', 'Sobremonte', 'Pontejo', '09167671046', 20, 'Male');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `audit_logs_table`
--
ALTER TABLE `audit_logs_table`
  ADD PRIMARY KEY (`log_id`),
  ADD KEY `idx_teacher_id` (`teacher_id`),
  ADD KEY `idx_action` (`action`),
  ADD KEY `idx_created_at` (`created_at`);

--
-- Indexes for table `categories`
--
ALTER TABLE `categories`
  ADD PRIMARY KEY (`category_id`);

--
-- Indexes for table `final_exam_result`
--
ALTER TABLE `final_exam_result`
  ADD PRIMARY KEY (`exam_id`),
  ADD KEY `lesson_id` (`lesson_id`),
  ADD KEY `student_id` (`student_id`);

--
-- Indexes for table `lessons`
--
ALTER TABLE `lessons`
  ADD PRIMARY KEY (`lesson_id`);

--
-- Indexes for table `password_resets`
--
ALTER TABLE `password_resets`
  ADD PRIMARY KEY (`id`),
  ADD KEY `email` (`email`),
  ADD KEY `token` (`token`);

--
-- Indexes for table `password_resets_teacher`
--
ALTER TABLE `password_resets_teacher`
  ADD PRIMARY KEY (`id`),
  ADD KEY `email` (`email`),
  ADD KEY `token` (`token`);

--
-- Indexes for table `quizzes`
--
ALTER TABLE `quizzes`
  ADD PRIMARY KEY (`quizzes_id`);

--
-- Indexes for table `sections`
--
ALTER TABLE `sections`
  ADD PRIMARY KEY (`section_id`);

--
-- Indexes for table `students`
--
ALTER TABLE `students`
  ADD PRIMARY KEY (`student_id`);

--
-- Indexes for table `students_badge_table`
--
ALTER TABLE `students_badge_table`
  ADD PRIMARY KEY (`badge_id`),
  ADD UNIQUE KEY `unique_student_badge` (`student_id`,`badge_name`);

--
-- Indexes for table `student_activity_progress`
--
ALTER TABLE `student_activity_progress`
  ADD PRIMARY KEY (`quizzes_progress_id`),
  ADD UNIQUE KEY `unique_student_quiz` (`student_id`,`quizzes_id`),
  ADD KEY `activity_id` (`quizzes_id`);

--
-- Indexes for table `student_progress`
--
ALTER TABLE `student_progress`
  ADD PRIMARY KEY (`progress_id`),
  ADD KEY `lesson_id` (`lesson_id`);

--
-- Indexes for table `teacher`
--
ALTER TABLE `teacher`
  ADD PRIMARY KEY (`teacher_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `audit_logs_table`
--
ALTER TABLE `audit_logs_table`
  MODIFY `log_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `final_exam_result`
--
ALTER TABLE `final_exam_result`
  MODIFY `exam_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `lessons`
--
ALTER TABLE `lessons`
  MODIFY `lesson_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `password_resets`
--
ALTER TABLE `password_resets`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=23;

--
-- AUTO_INCREMENT for table `password_resets_teacher`
--
ALTER TABLE `password_resets_teacher`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT for table `quizzes`
--
ALTER TABLE `quizzes`
  MODIFY `quizzes_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=33;

--
-- AUTO_INCREMENT for table `sections`
--
ALTER TABLE `sections`
  MODIFY `section_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `students`
--
ALTER TABLE `students`
  MODIFY `student_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `students_badge_table`
--
ALTER TABLE `students_badge_table`
  MODIFY `badge_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `student_activity_progress`
--
ALTER TABLE `student_activity_progress`
  MODIFY `quizzes_progress_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `student_progress`
--
ALTER TABLE `student_progress`
  MODIFY `progress_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `teacher`
--
ALTER TABLE `teacher`
  MODIFY `teacher_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `final_exam_result`
--
ALTER TABLE `final_exam_result`
  ADD CONSTRAINT `final_exam_result_ibfk_1` FOREIGN KEY (`lesson_id`) REFERENCES `lessons` (`lesson_id`),
  ADD CONSTRAINT `final_exam_result_ibfk_2` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`);

--
-- Constraints for table `students_badge_table`
--
ALTER TABLE `students_badge_table`
  ADD CONSTRAINT `students_badge_table_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`) ON DELETE CASCADE;

--
-- Constraints for table `student_progress`
--
ALTER TABLE `student_progress`
  ADD CONSTRAINT `student_progress_ibfk_1` FOREIGN KEY (`lesson_id`) REFERENCES `lessons` (`lesson_id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
