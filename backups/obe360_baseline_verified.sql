-- MySQL dump 10.13  Distrib 8.0.43, for Win64 (x86_64)
--
-- Host: 127.0.0.1    Database: obe360
-- ------------------------------------------------------
-- Server version	8.0.43

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `assessment_co_mapping`
--

DROP TABLE IF EXISTS `assessment_co_mapping`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `assessment_co_mapping` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `assessment_id` int unsigned NOT NULL,
  `co_id` int unsigned NOT NULL,
  `max_marks_for_co` decimal(6,2) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_assess_co` (`assessment_id`,`co_id`),
  KEY `fk_acm_co` (`co_id`),
  CONSTRAINT `fk_acm_assess` FOREIGN KEY (`assessment_id`) REFERENCES `assessments` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_acm_co` FOREIGN KEY (`co_id`) REFERENCES `course_outcomes` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `assessment_co_mapping`
--

LOCK TABLES `assessment_co_mapping` WRITE;
/*!40000 ALTER TABLE `assessment_co_mapping` DISABLE KEYS */;
INSERT INTO `assessment_co_mapping` VALUES (1,2,4,10.00),(2,2,5,10.00);
/*!40000 ALTER TABLE `assessment_co_mapping` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `assessment_student_statuses`
--

DROP TABLE IF EXISTS `assessment_student_statuses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `assessment_student_statuses` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `assessment_id` int unsigned NOT NULL,
  `student_id` int unsigned NOT NULL,
  `attendance_status` enum('present','absent','exempted','unevaluated') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'unevaluated',
  `status_reason` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `updated_by` int unsigned NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_assess_student_status` (`assessment_id`,`student_id`),
  KEY `idx_ass_student` (`student_id`),
  KEY `fk_ass_updated_by` (`updated_by`),
  CONSTRAINT `fk_ass_assessment` FOREIGN KEY (`assessment_id`) REFERENCES `assessments` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_ass_student` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_ass_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `assessment_student_statuses`
--

LOCK TABLES `assessment_student_statuses` WRITE;
/*!40000 ALTER TABLE `assessment_student_statuses` DISABLE KEYS */;
INSERT INTO `assessment_student_statuses` VALUES (1,1,6,'present',NULL,4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(2,1,7,'present',NULL,4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(3,1,8,'present',NULL,4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(4,1,9,'present',NULL,4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(5,1,10,'absent','Medical leave documented',4,'2026-12-02 03:59:06','2026-12-02 03:59:06');
/*!40000 ALTER TABLE `assessment_student_statuses` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `assessment_types`
--

DROP TABLE IF EXISTS `assessment_types`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `assessment_types` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `category` enum('direct','indirect') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'direct',
  `default_weight_pct` decimal(5,2) NOT NULL DEFAULT '100.00',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_at_code` (`code`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `assessment_types`
--

LOCK TABLES `assessment_types` WRITE;
/*!40000 ALTER TABLE `assessment_types` DISABLE KEYS */;
INSERT INTO `assessment_types` VALUES (1,'CIA1','Continuous Internal Assessment 1','direct',40.00),(2,'CIA2','Continuous Internal Assessment 2','direct',40.00),(3,'ENDSEM','End Semester Examination','direct',60.00),(4,'ASSIGNMENT','Course Assignment / Lab','direct',20.00),(5,'SURVEY','Course Exit Indirect Survey','indirect',100.00);
/*!40000 ALTER TABLE `assessment_types` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `assessments`
--

DROP TABLE IF EXISTS `assessments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `assessments` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `course_id` int unsigned NOT NULL,
  `assessment_type_id` int unsigned NOT NULL,
  `exam_paper_id` int unsigned DEFAULT NULL,
  `title` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `assessment_date` date NOT NULL,
  `max_marks` decimal(6,2) NOT NULL,
  `weight_in_direct_pct` decimal(5,2) NOT NULL DEFAULT '100.00',
  `is_published` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` int unsigned NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_assess_course` (`course_id`,`is_published`),
  KEY `idx_assess_paper` (`exam_paper_id`),
  KEY `fk_assess_type` (`assessment_type_id`),
  KEY `fk_assess_created_by` (`created_by`),
  CONSTRAINT `fk_assess_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_assess_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_assess_paper` FOREIGN KEY (`exam_paper_id`) REFERENCES `exam_papers` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_assess_type` FOREIGN KEY (`assessment_type_id`) REFERENCES `assessment_types` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `assessments`
--

LOCK TABLES `assessments` WRITE;
/*!40000 ALTER TABLE `assessments` DISABLE KEYS */;
INSERT INTO `assessments` VALUES (1,1,1,1,'CS301 CIA-1 Exam','2026-10-15',26.00,60.00,1,4,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(2,1,4,NULL,'CS301 Graph & Sorting Lab','2026-11-05',20.00,40.00,1,4,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL);
/*!40000 ALTER TABLE `assessments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `attainment_snapshots`
--

DROP TABLE IF EXISTS `attainment_snapshots`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `attainment_snapshots` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `course_id` int unsigned NOT NULL,
  `assessment_id` int unsigned DEFAULT NULL,
  `snapshot_type` enum('assessment','course_overall','po_overall') COLLATE utf8mb4_unicode_ci NOT NULL,
  `outcome_type` enum('CO','PO') COLLATE utf8mb4_unicode_ci NOT NULL,
  `outcome_id` int unsigned NOT NULL,
  `direct_pct` decimal(5,2) DEFAULT NULL,
  `indirect_pct` decimal(5,2) DEFAULT NULL,
  `effective_direct_weight_pct` decimal(5,2) NOT NULL,
  `effective_indirect_weight_pct` decimal(5,2) NOT NULL,
  `final_pct` decimal(5,2) NOT NULL,
  `target_pct` decimal(5,2) NOT NULL,
  `attainment_level` tinyint unsigned NOT NULL,
  `students_present_evaluated` int unsigned NOT NULL DEFAULT '0',
  `students_attained` int unsigned NOT NULL DEFAULT '0',
  `students_absent` int unsigned NOT NULL DEFAULT '0',
  `students_exempted` int unsigned NOT NULL DEFAULT '0',
  `students_unevaluated` int unsigned NOT NULL DEFAULT '0',
  `calculated_by` int unsigned NOT NULL,
  `calculated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_snap_course_type` (`course_id`,`snapshot_type`,`outcome_type`,`calculated_at`),
  KEY `idx_snap_assessment` (`assessment_id`),
  KEY `fk_snap_calc_by` (`calculated_by`),
  CONSTRAINT `fk_snap_assessment` FOREIGN KEY (`assessment_id`) REFERENCES `assessments` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_snap_calc_by` FOREIGN KEY (`calculated_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_snap_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `chk_snap_level` CHECK ((`attainment_level` between 0 and 3))
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `attainment_snapshots`
--

LOCK TABLES `attainment_snapshots` WRITE;
/*!40000 ALTER TABLE `attainment_snapshots` DISABLE KEYS */;
INSERT INTO `attainment_snapshots` VALUES (1,1,1,'assessment','CO',1,100.00,NULL,100.00,0.00,100.00,65.00,3,4,4,1,0,0,4,'2026-12-02 03:59:06'),(2,1,1,'assessment','CO',2,75.00,NULL,100.00,0.00,75.00,65.00,3,4,3,1,0,0,4,'2026-12-02 03:59:06'),(3,1,1,'assessment','CO',3,50.00,NULL,100.00,0.00,50.00,60.00,1,4,2,1,0,0,4,'2026-12-02 03:59:06');
/*!40000 ALTER TABLE `attainment_snapshots` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `audit_logs`
--

DROP TABLE IF EXISTS `audit_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `audit_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned DEFAULT NULL,
  `user_role` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `action` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `entity_type` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `entity_id` int unsigned DEFAULT NULL,
  `old_values` json DEFAULT NULL,
  `new_values` json DEFAULT NULL,
  `changed_fields` json DEFAULT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_audit_action_time` (`action`,`created_at`),
  KEY `idx_audit_entity` (`entity_type`,`entity_id`),
  KEY `idx_audit_user` (`user_id`,`created_at`),
  CONSTRAINT `fk_audit_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=22 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `audit_logs`
--

LOCK TABLES `audit_logs` WRITE;
/*!40000 ALTER TABLE `audit_logs` DISABLE KEYS */;
INSERT INTO `audit_logs` VALUES (1,2,'admin','SYSTEM_SEED_COMPLETED','system',NULL,NULL,'{\"users\": 10, \"courses\": 3, \"assessments\": 2, \"exam_papers\": 3, \"co_po_matrix\": 78, \"course_units\": 15, \"obe_settings\": 1, \"question_bank\": 54, \"course_outcomes\": 15, \"student_courses\": 15, \"program_outcomes\": 12, \"remedial_actions\": 2}',NULL,'127.0.0.1',NULL,'2026-12-02 03:59:06'),(2,1,'hod','USER_LOGIN','users',1,NULL,'{\"role\": \"hod\", \"username\": \"hod_cs\"}',NULL,'::1',NULL,'2026-12-02 03:59:22'),(3,1,'hod','UNAUTHORIZED_ACCESS_ATTEMPT','route',NULL,NULL,'{\"uri\": \"/obe360/student/dashboard.php\", \"actual_role\": \"hod\", \"required_role\": [\"student\"]}',NULL,'::1',NULL,'2026-12-02 03:59:22'),(4,1,'hod','UNAUTHORIZED_ACCESS_ATTEMPT','route',NULL,NULL,'{\"uri\": \"/obe360/api/session_status.php?role=student\", \"actual_role\": \"hod\", \"required_role\": [\"student\"]}',NULL,'::1',NULL,'2026-12-02 03:59:22'),(5,1,'hod','USER_LOGOUT','users',1,NULL,'{\"username\": \"hod_cs\"}',NULL,'::1',NULL,'2026-12-02 03:59:22'),(6,2,'admin','USER_LOGIN','users',2,NULL,'{\"role\": \"admin\", \"username\": \"admin\"}',NULL,'::1',NULL,'2026-12-02 03:59:22'),(7,2,'admin','UNAUTHORIZED_ACCESS_ATTEMPT','route',NULL,NULL,'{\"uri\": \"/obe360/hod/dashboard.php\", \"actual_role\": \"admin\", \"required_role\": [\"hod\"]}',NULL,'::1',NULL,'2026-12-02 03:59:22'),(8,2,'admin','UNAUTHORIZED_ACCESS_ATTEMPT','route',NULL,NULL,'{\"uri\": \"/obe360/api/session_status.php?role=hod\", \"actual_role\": \"admin\", \"required_role\": [\"hod\"]}',NULL,'::1',NULL,'2026-12-02 03:59:22'),(9,2,'admin','USER_LOGOUT','users',2,NULL,'{\"username\": \"admin\"}',NULL,'::1',NULL,'2026-12-02 03:59:22'),(10,3,'exam_cell','USER_LOGIN','users',3,NULL,'{\"role\": \"exam_cell\", \"username\": \"exam_cell\"}',NULL,'::1',NULL,'2026-12-02 03:59:23'),(11,3,'exam_cell','UNAUTHORIZED_ACCESS_ATTEMPT','route',NULL,NULL,'{\"uri\": \"/obe360/faculty/dashboard.php\", \"actual_role\": \"exam_cell\", \"required_role\": [\"faculty\"]}',NULL,'::1',NULL,'2026-12-02 03:59:23'),(12,3,'exam_cell','UNAUTHORIZED_ACCESS_ATTEMPT','route',NULL,NULL,'{\"uri\": \"/obe360/api/session_status.php?role=faculty\", \"actual_role\": \"exam_cell\", \"required_role\": [\"faculty\"]}',NULL,'::1',NULL,'2026-12-02 03:59:23'),(13,3,'exam_cell','USER_LOGOUT','users',3,NULL,'{\"username\": \"exam_cell\"}',NULL,'::1',NULL,'2026-12-02 03:59:23'),(14,4,'faculty','USER_LOGIN','users',4,NULL,'{\"role\": \"faculty\", \"username\": \"fac_sharma\"}',NULL,'::1',NULL,'2026-12-02 03:59:23'),(15,4,'faculty','UNAUTHORIZED_ACCESS_ATTEMPT','route',NULL,NULL,'{\"uri\": \"/obe360/exam_cell/dashboard.php\", \"actual_role\": \"faculty\", \"required_role\": [\"exam_cell\"]}',NULL,'::1',NULL,'2026-12-02 03:59:23'),(16,4,'faculty','UNAUTHORIZED_ACCESS_ATTEMPT','route',NULL,NULL,'{\"uri\": \"/obe360/api/session_status.php?role=exam_cell\", \"actual_role\": \"faculty\", \"required_role\": [\"exam_cell\"]}',NULL,'::1',NULL,'2026-12-02 03:59:23'),(17,4,'faculty','USER_LOGOUT','users',4,NULL,'{\"username\": \"fac_sharma\"}',NULL,'::1',NULL,'2026-12-02 03:59:23'),(18,6,'student','USER_LOGIN','users',6,NULL,'{\"role\": \"student\", \"username\": \"stu_101\"}',NULL,'::1',NULL,'2026-12-02 03:59:23'),(19,6,'student','UNAUTHORIZED_ACCESS_ATTEMPT','route',NULL,NULL,'{\"uri\": \"/obe360/faculty/dashboard.php\", \"actual_role\": \"student\", \"required_role\": [\"faculty\"]}',NULL,'::1',NULL,'2026-12-02 03:59:23'),(20,6,'student','UNAUTHORIZED_ACCESS_ATTEMPT','route',NULL,NULL,'{\"uri\": \"/obe360/api/session_status.php?role=faculty\", \"actual_role\": \"student\", \"required_role\": [\"faculty\"]}',NULL,'::1',NULL,'2026-12-02 03:59:23'),(21,6,'student','USER_LOGOUT','users',6,NULL,'{\"username\": \"stu_101\"}',NULL,'::1',NULL,'2026-12-02 03:59:23');
/*!40000 ALTER TABLE `audit_logs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `co_po_matrix`
--

DROP TABLE IF EXISTS `co_po_matrix`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `co_po_matrix` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `co_id` int unsigned NOT NULL,
  `po_id` int unsigned NOT NULL,
  `correlation_level` tinyint unsigned NOT NULL DEFAULT '0',
  `rationale` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `updated_by` int unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_co_po` (`co_id`,`po_id`),
  KEY `idx_copo_po` (`po_id`),
  KEY `fk_copo_updated_by` (`updated_by`),
  CONSTRAINT `fk_copo_co` FOREIGN KEY (`co_id`) REFERENCES `course_outcomes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_copo_po` FOREIGN KEY (`po_id`) REFERENCES `program_outcomes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_copo_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `chk_copo_level` CHECK ((`correlation_level` between 0 and 3))
) ENGINE=InnoDB AUTO_INCREMENT=79 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `co_po_matrix`
--

LOCK TABLES `co_po_matrix` WRITE;
/*!40000 ALTER TABLE `co_po_matrix` DISABLE KEYS */;
INSERT INTO `co_po_matrix` VALUES (1,1,1,3,'CS301 CO1 aligns with PO1 at level 3',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(2,1,2,3,'CS301 CO1 aligns with PO2 at level 3',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(3,1,3,1,'CS301 CO1 aligns with PO3 at level 1',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(4,1,4,1,'CS301 CO1 aligns with PO4 at level 1',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(5,1,12,1,'CS301 CO1 aligns with PO12 at level 1',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(6,2,1,3,'CS301 CO2 aligns with PO1 at level 3',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(7,2,2,2,'CS301 CO2 aligns with PO2 at level 2',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(8,2,3,3,'CS301 CO2 aligns with PO3 at level 3',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(9,2,5,2,'CS301 CO2 aligns with PO5 at level 2',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(10,2,9,1,'CS301 CO2 aligns with PO9 at level 1',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(11,3,1,2,'CS301 CO3 aligns with PO1 at level 2',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(12,3,2,3,'CS301 CO3 aligns with PO2 at level 3',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(13,3,3,3,'CS301 CO3 aligns with PO3 at level 3',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(14,3,4,2,'CS301 CO3 aligns with PO4 at level 2',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(15,3,5,2,'CS301 CO3 aligns with PO5 at level 2',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(16,4,1,2,'CS301 CO4 aligns with PO1 at level 2',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(17,4,2,3,'CS301 CO4 aligns with PO2 at level 3',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(18,4,3,2,'CS301 CO4 aligns with PO3 at level 2',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(19,4,4,3,'CS301 CO4 aligns with PO4 at level 3',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(20,4,12,2,'CS301 CO4 aligns with PO12 at level 2',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(21,5,1,2,'CS301 CO5 aligns with PO1 at level 2',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(22,5,2,2,'CS301 CO5 aligns with PO2 at level 2',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(23,5,3,3,'CS301 CO5 aligns with PO3 at level 3',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(24,5,4,2,'CS301 CO5 aligns with PO4 at level 2',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(25,5,5,3,'CS301 CO5 aligns with PO5 at level 3',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(26,5,11,1,'CS301 CO5 aligns with PO11 at level 1',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(27,6,1,3,'CS302 CO1 aligns with PO1 at level 3',5,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(28,6,2,3,'CS302 CO1 aligns with PO2 at level 3',5,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(29,6,3,1,'CS302 CO1 aligns with PO3 at level 1',5,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(30,6,4,1,'CS302 CO1 aligns with PO4 at level 1',5,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(31,6,12,1,'CS302 CO1 aligns with PO12 at level 1',5,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(32,7,1,3,'CS302 CO2 aligns with PO1 at level 3',5,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(33,7,2,2,'CS302 CO2 aligns with PO2 at level 2',5,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(34,7,3,3,'CS302 CO2 aligns with PO3 at level 3',5,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(35,7,5,2,'CS302 CO2 aligns with PO5 at level 2',5,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(36,7,9,1,'CS302 CO2 aligns with PO9 at level 1',5,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(37,8,1,2,'CS302 CO3 aligns with PO1 at level 2',5,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(38,8,2,3,'CS302 CO3 aligns with PO2 at level 3',5,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(39,8,3,3,'CS302 CO3 aligns with PO3 at level 3',5,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(40,8,4,2,'CS302 CO3 aligns with PO4 at level 2',5,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(41,8,5,2,'CS302 CO3 aligns with PO5 at level 2',5,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(42,9,1,2,'CS302 CO4 aligns with PO1 at level 2',5,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(43,9,2,3,'CS302 CO4 aligns with PO2 at level 3',5,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(44,9,3,2,'CS302 CO4 aligns with PO3 at level 2',5,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(45,9,4,3,'CS302 CO4 aligns with PO4 at level 3',5,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(46,9,12,2,'CS302 CO4 aligns with PO12 at level 2',5,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(47,10,1,2,'CS302 CO5 aligns with PO1 at level 2',5,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(48,10,2,2,'CS302 CO5 aligns with PO2 at level 2',5,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(49,10,3,3,'CS302 CO5 aligns with PO3 at level 3',5,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(50,10,4,2,'CS302 CO5 aligns with PO4 at level 2',5,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(51,10,5,3,'CS302 CO5 aligns with PO5 at level 3',5,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(52,10,11,1,'CS302 CO5 aligns with PO11 at level 1',5,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(53,11,1,3,'CS303 CO1 aligns with PO1 at level 3',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(54,11,2,3,'CS303 CO1 aligns with PO2 at level 3',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(55,11,3,1,'CS303 CO1 aligns with PO3 at level 1',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(56,11,4,1,'CS303 CO1 aligns with PO4 at level 1',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(57,11,12,1,'CS303 CO1 aligns with PO12 at level 1',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(58,12,1,3,'CS303 CO2 aligns with PO1 at level 3',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(59,12,2,2,'CS303 CO2 aligns with PO2 at level 2',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(60,12,3,3,'CS303 CO2 aligns with PO3 at level 3',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(61,12,5,2,'CS303 CO2 aligns with PO5 at level 2',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(62,12,9,1,'CS303 CO2 aligns with PO9 at level 1',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(63,13,1,2,'CS303 CO3 aligns with PO1 at level 2',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(64,13,2,3,'CS303 CO3 aligns with PO2 at level 3',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(65,13,3,3,'CS303 CO3 aligns with PO3 at level 3',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(66,13,4,2,'CS303 CO3 aligns with PO4 at level 2',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(67,13,5,2,'CS303 CO3 aligns with PO5 at level 2',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(68,14,1,2,'CS303 CO4 aligns with PO1 at level 2',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(69,14,2,3,'CS303 CO4 aligns with PO2 at level 3',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(70,14,3,2,'CS303 CO4 aligns with PO3 at level 2',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(71,14,4,3,'CS303 CO4 aligns with PO4 at level 3',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(72,14,12,2,'CS303 CO4 aligns with PO12 at level 2',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(73,15,1,2,'CS303 CO5 aligns with PO1 at level 2',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(74,15,2,2,'CS303 CO5 aligns with PO2 at level 2',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(75,15,3,3,'CS303 CO5 aligns with PO3 at level 3',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(76,15,4,2,'CS303 CO5 aligns with PO4 at level 2',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(77,15,5,3,'CS303 CO5 aligns with PO5 at level 3',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(78,15,11,1,'CS303 CO5 aligns with PO11 at level 1',4,'2026-12-02 03:59:06','2026-12-02 03:59:06');
/*!40000 ALTER TABLE `co_po_matrix` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `course_outcomes`
--

DROP TABLE IF EXISTS `course_outcomes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `course_outcomes` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `course_id` int unsigned NOT NULL,
  `unit_id` int unsigned DEFAULT NULL,
  `co_code` varchar(15) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `bloom_level` enum('L1','L2','L3','L4','L5','L6') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'L2',
  `target_attainment_pct` decimal(5,2) NOT NULL DEFAULT '60.00',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_course_co` (`course_id`,`co_code`),
  KEY `idx_co_unit` (`unit_id`),
  CONSTRAINT `fk_co_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_co_unit` FOREIGN KEY (`unit_id`) REFERENCES `course_units` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=16 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `course_outcomes`
--

LOCK TABLES `course_outcomes` WRITE;
/*!40000 ALTER TABLE `course_outcomes` DISABLE KEYS */;
INSERT INTO `course_outcomes` VALUES (1,1,1,'CO1','Analyze algorithmic time and space complexity using asymptotic notations.','L4',65.00,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(2,1,2,'CO2','Implement linear data structures including stacks, queues, and linked lists.','L3',65.00,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(3,1,3,'CO3','Construct and balance hierarchical tree structures such as BST and AVL trees.','L3',60.00,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(4,1,4,'CO4','Apply graph algorithms for shortest path and minimum spanning tree problems.','L4',60.00,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(5,1,5,'CO5','Evaluate sorting, searching, and hashing strategies for performance trade-offs.','L5',60.00,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(6,2,6,'CO1','Design conceptual ER models and translate them into relational schemas.','L3',65.00,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(7,2,7,'CO2','Formulate complex SQL queries, views, and integrity constraints.','L3',65.00,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(8,2,8,'CO3','Normalize relational schemas up to BCNF using functional dependencies.','L4',60.00,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(9,2,9,'CO4','Analyze concurrency control protocols and recovery mechanisms for ACID transactions.','L4',60.00,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(10,2,10,'CO5','Evaluate indexing structures and query execution plans for database tuning.','L5',60.00,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(11,3,11,'CO1','Explain operating system architectures, system calls, and process lifecycles.','L2',65.00,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(12,3,12,'CO2','Apply CPU scheduling algorithms and synchronization primitives to prevent race conditions.','L3',65.00,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(13,3,13,'CO3','Analyze deadlock conditions and apply Banker algorithm for safe state verification.','L4',60.00,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(14,3,14,'CO4','Evaluate paging, segmentation, and virtual memory page replacement policies.','L5',60.00,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(15,3,15,'CO5','Design file allocation and disk scheduling strategies for I/O efficiency.','L3',60.00,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL);
/*!40000 ALTER TABLE `course_outcomes` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `course_units`
--

DROP TABLE IF EXISTS `course_units`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `course_units` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `course_id` int unsigned NOT NULL,
  `unit_number` tinyint unsigned NOT NULL,
  `unit_title` varchar(180) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_course_unit` (`course_id`,`unit_number`),
  CONSTRAINT `fk_course_units_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=16 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `course_units`
--

LOCK TABLES `course_units` WRITE;
/*!40000 ALTER TABLE `course_units` DISABLE KEYS */;
INSERT INTO `course_units` VALUES (1,1,1,'Asymptotic Analysis & Arrays','Time/space complexity, Big-O notation, sparse matrices, recursion','2026-12-02 03:59:06','2026-12-02 03:59:06'),(2,1,2,'Stacks, Queues & Linked Lists','Circular queues, priority queues, singly/doubly linked lists','2026-12-02 03:59:06','2026-12-02 03:59:06'),(3,1,3,'Trees & Binary Search Trees','Tree traversals, BST operations, AVL rotations, B-Trees','2026-12-02 03:59:06','2026-12-02 03:59:06'),(4,1,4,'Graphs & Traversal Algorithms','BFS, DFS, Dijkstra, MST (Prim/Kruskal), topological sort','2026-12-02 03:59:06','2026-12-02 03:59:06'),(5,1,5,'Sorting, Searching & Hashing','QuickSort, MergeSort, HeapSort, hash collision resolution','2026-12-02 03:59:06','2026-12-02 03:59:06'),(6,2,1,'ER Modeling & Relational Algebra','EER diagrams, relational schema mapping, selection/projection/join','2026-12-02 03:59:06','2026-12-02 03:59:06'),(7,2,2,'SQL Queries & Integrity Constraints','DDL, DML, nested subqueries, views, triggers, assertions','2026-12-02 03:59:06','2026-12-02 03:59:06'),(8,2,3,'Normalization & Functional Dependencies','1NF, 2NF, 3NF, BCNF, lossless join, dependency preservation','2026-12-02 03:59:06','2026-12-02 03:59:06'),(9,2,4,'Transaction Management & Concurrency','ACID properties, serializability, 2PL, deadlock handling','2026-12-02 03:59:06','2026-12-02 03:59:06'),(10,2,5,'Indexing, Hashing & Query Optimization','B+ Trees, static/dynamic hashing, cost-based query plans','2026-12-02 03:59:06','2026-12-02 03:59:06'),(11,3,1,'OS Architecture & Process Management','System calls, process states, PCB, threads, IPC','2026-12-02 03:59:06','2026-12-02 03:59:06'),(12,3,2,'CPU Scheduling & Synchronization','FCFS, SJF, RR, MLFQ, semaphores, monitors, classic problems','2026-12-02 03:59:06','2026-12-02 03:59:06'),(13,3,3,'Deadlocks & Handling Strategies','Resource allocation graphs, Banker algorithm, prevention/recovery','2026-12-02 03:59:06','2026-12-02 03:59:06'),(14,3,4,'Memory Management & Virtual Memory','Paging, segmentation, TLB, page replacement (LRU/FIFO/Optimal)','2026-12-02 03:59:06','2026-12-02 03:59:06'),(15,3,5,'File Systems & Disk Scheduling','Inodes, directory structure, FCFS/SCAN/C-SCAN disk scheduling','2026-12-02 03:59:06','2026-12-02 03:59:06');
/*!40000 ALTER TABLE `course_units` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `courses`
--

DROP TABLE IF EXISTS `courses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `courses` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `course_code` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `course_name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `department` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `semester` tinyint unsigned NOT NULL,
  `credits` tinyint unsigned NOT NULL DEFAULT '4',
  `academic_year` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `faculty_id` int unsigned DEFAULT NULL,
  `co_target_pct` decimal(5,2) NOT NULL DEFAULT '60.00',
  `student_pass_threshold_pct` decimal(5,2) NOT NULL DEFAULT '50.00',
  `direct_weight_pct` decimal(5,2) NOT NULL DEFAULT '80.00',
  `indirect_weight_pct` decimal(5,2) NOT NULL DEFAULT '20.00',
  `level_3_min_pct` decimal(5,2) NOT NULL DEFAULT '70.00',
  `level_2_min_pct` decimal(5,2) NOT NULL DEFAULT '60.00',
  `level_1_min_pct` decimal(5,2) NOT NULL DEFAULT '50.00',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_courses_code` (`course_code`),
  KEY `idx_courses_faculty` (`faculty_id`),
  KEY `idx_courses_dept_sem` (`department`,`semester`),
  CONSTRAINT `fk_courses_faculty` FOREIGN KEY (`faculty_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `chk_courses_levels` CHECK (((`level_1_min_pct` < `level_2_min_pct`) and (`level_2_min_pct` < `level_3_min_pct`))),
  CONSTRAINT `chk_courses_weights` CHECK (((`direct_weight_pct` >= 0) and (`indirect_weight_pct` >= 0) and ((`direct_weight_pct` + `indirect_weight_pct`) > 0)))
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `courses`
--

LOCK TABLES `courses` WRITE;
/*!40000 ALTER TABLE `courses` DISABLE KEYS */;
INSERT INTO `courses` VALUES (1,'CS301','Data Structures','Computer Science & Engineering',4,4,'2026-27',4,60.00,50.00,80.00,20.00,70.00,60.00,50.00,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(2,'CS302','Database Management Systems','Computer Science & Engineering',4,4,'2026-27',5,60.00,50.00,80.00,20.00,70.00,60.00,50.00,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(3,'CS303','Operating Systems','Computer Science & Engineering',4,4,'2026-27',4,60.00,50.00,80.00,20.00,70.00,60.00,50.00,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL);
/*!40000 ALTER TABLE `courses` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `descriptive_rubric_scores`
--

DROP TABLE IF EXISTS `descriptive_rubric_scores`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `descriptive_rubric_scores` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `assessment_id` int unsigned NOT NULL,
  `rubric_id` int unsigned NOT NULL,
  `student_id` int unsigned NOT NULL,
  `marks_awarded` decimal(5,2) NOT NULL,
  `feedback` text COLLATE utf8mb4_unicode_ci,
  `evaluated_by` int unsigned NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_rubric_student` (`assessment_id`,`rubric_id`,`student_id`),
  KEY `idx_drs_student` (`student_id`),
  KEY `fk_drs_rubric` (`rubric_id`),
  KEY `fk_drs_evaluated_by` (`evaluated_by`),
  CONSTRAINT `fk_drs_assessment` FOREIGN KEY (`assessment_id`) REFERENCES `assessments` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_drs_evaluated_by` FOREIGN KEY (`evaluated_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_drs_rubric` FOREIGN KEY (`rubric_id`) REFERENCES `descriptive_rubrics` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_drs_student` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `chk_drs_marks` CHECK ((`marks_awarded` >= 0))
) ENGINE=InnoDB AUTO_INCREMENT=25 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `descriptive_rubric_scores`
--

LOCK TABLES `descriptive_rubric_scores` WRITE;
/*!40000 ALTER TABLE `descriptive_rubric_scores` DISABLE KEYS */;
INSERT INTO `descriptive_rubric_scores` VALUES (1,1,1,6,2.00,'Clear base case.',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(2,1,2,6,3.50,'Good Master Theorem steps.',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(3,1,3,6,1.50,'Proper asymptotic bound.',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(4,1,4,6,2.50,'Check balance factor after insertion.',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(5,1,5,6,2.00,'Verify BF signs.',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(6,1,6,6,2.00,'Practice LL/LR rotations.',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(7,1,1,7,2.00,'Clear base case.',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(8,1,2,7,3.00,'Good Master Theorem steps.',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(9,1,3,7,1.50,'Proper asymptotic bound.',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(10,1,4,7,3.00,'Check balance factor after insertion.',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(11,1,5,7,2.00,'Verify BF signs.',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(12,1,6,7,2.00,'Practice LL/LR rotations.',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(13,1,1,8,1.50,'Clear base case.',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(14,1,2,8,2.00,'Good Master Theorem steps.',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(15,1,3,8,1.00,'Proper asymptotic bound.',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(16,1,4,8,1.50,'Check balance factor after insertion.',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(17,1,5,8,0.50,'Verify BF signs.',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(18,1,6,8,0.50,'Practice LL/LR rotations.',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(19,1,1,9,2.00,'Clear base case.',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(20,1,2,9,2.50,'Good Master Theorem steps.',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(21,1,3,9,1.00,'Proper asymptotic bound.',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(22,1,4,9,1.00,'Check balance factor after insertion.',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(23,1,5,9,0.50,'Verify BF signs.',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(24,1,6,9,0.50,'Practice LL/LR rotations.',4,'2026-12-02 03:59:06','2026-12-02 03:59:06');
/*!40000 ALTER TABLE `descriptive_rubric_scores` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `descriptive_rubrics`
--

DROP TABLE IF EXISTS `descriptive_rubrics`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `descriptive_rubrics` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `exam_paper_question_id` int unsigned NOT NULL,
  `criterion_name` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `max_marks` decimal(5,2) NOT NULL,
  `display_order` tinyint unsigned NOT NULL DEFAULT '1',
  `created_by` int unsigned NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_dr_epq` (`exam_paper_question_id`,`display_order`),
  KEY `fk_dr_created_by` (`created_by`),
  CONSTRAINT `fk_dr_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_dr_epq` FOREIGN KEY (`exam_paper_question_id`) REFERENCES `exam_paper_questions` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `chk_dr_max_marks` CHECK ((`max_marks` > 0))
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `descriptive_rubrics`
--

LOCK TABLES `descriptive_rubrics` WRITE;
/*!40000 ALTER TABLE `descriptive_rubrics` DISABLE KEYS */;
INSERT INTO `descriptive_rubrics` VALUES (1,6,'Recurrence Formulation',2.00,1,4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(2,6,'Master Theorem Derivation',4.00,2,4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(3,6,'Conclusion & Notation',2.00,3,4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(4,7,'Insertion Sequence Steps',3.00,1,4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(5,7,'Balance Factor Checks',2.00,2,4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(6,7,'AVL Rotation Accuracy',3.00,3,4,'2026-12-02 03:59:06','2026-12-02 03:59:06');
/*!40000 ALTER TABLE `descriptive_rubrics` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `exam_paper_questions`
--

DROP TABLE IF EXISTS `exam_paper_questions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `exam_paper_questions` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `exam_paper_id` int unsigned NOT NULL,
  `question_id` int unsigned NOT NULL,
  `section_name` enum('Part A','Part B') COLLATE utf8mb4_unicode_ci NOT NULL,
  `question_number` varchar(15) COLLATE utf8mb4_unicode_ci NOT NULL,
  `display_order` smallint unsigned NOT NULL,
  `allocated_marks` decimal(5,2) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ep_question` (`exam_paper_id`,`question_id`),
  UNIQUE KEY `uq_ep_qnum` (`exam_paper_id`,`question_number`),
  KEY `idx_epq_question` (`question_id`),
  CONSTRAINT `fk_epq_paper` FOREIGN KEY (`exam_paper_id`) REFERENCES `exam_papers` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_epq_question` FOREIGN KEY (`question_id`) REFERENCES `question_bank` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=22 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `exam_paper_questions`
--

LOCK TABLES `exam_paper_questions` WRITE;
/*!40000 ALTER TABLE `exam_paper_questions` DISABLE KEYS */;
INSERT INTO `exam_paper_questions` VALUES (1,1,1,'Part A','Q1',1,2.00,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(2,1,2,'Part A','Q2',2,2.00,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(3,1,3,'Part A','Q3',3,2.00,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(4,1,4,'Part A','Q4',4,2.00,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(5,1,5,'Part A','Q5',5,2.00,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(6,1,8,'Part B','Q6',6,8.00,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(7,1,9,'Part B','Q7',7,8.00,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(8,2,19,'Part A','Q1',1,2.00,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(9,2,20,'Part A','Q2',2,2.00,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(10,2,21,'Part A','Q3',3,2.00,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(11,2,23,'Part A','Q4',4,2.00,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(12,2,25,'Part A','Q5',5,2.00,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(13,2,26,'Part B','Q6',6,8.00,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(14,2,27,'Part B','Q7',7,8.00,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(15,3,37,'Part A','Q1',1,2.00,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(16,3,38,'Part A','Q2',2,2.00,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(17,3,40,'Part A','Q3',3,2.00,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(18,3,42,'Part A','Q4',4,2.00,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(19,3,43,'Part A','Q5',5,2.00,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(20,3,44,'Part B','Q6',6,8.00,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(21,3,45,'Part B','Q7',7,8.00,'2026-12-02 03:59:06','2026-12-02 03:59:06');
/*!40000 ALTER TABLE `exam_paper_questions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `exam_paper_revisions`
--

DROP TABLE IF EXISTS `exam_paper_revisions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `exam_paper_revisions` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `exam_paper_id` int unsigned NOT NULL,
  `version_number` smallint unsigned NOT NULL,
  `snapshot_event` enum('submitted','approved','rejected','locked','published','superseded') COLLATE utf8mb4_unicode_ci NOT NULL,
  `reason` text COLLATE utf8mb4_unicode_ci,
  `paper_metadata_json` json NOT NULL,
  `questions_snapshot_json` json NOT NULL,
  `created_by` int unsigned NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_epr_paper` (`exam_paper_id`,`version_number`),
  KEY `fk_epr_created_by` (`created_by`),
  CONSTRAINT `fk_epr_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_epr_paper` FOREIGN KEY (`exam_paper_id`) REFERENCES `exam_papers` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `exam_paper_revisions`
--

LOCK TABLES `exam_paper_revisions` WRITE;
/*!40000 ALTER TABLE `exam_paper_revisions` DISABLE KEYS */;
INSERT INTO `exam_paper_revisions` VALUES (1,1,1,'approved','HOD approved v1','{\"paper_code\": \"EX-CS301-2026-CIA1-V1\", \"total_marks\": 26}','[{\"q_id\": 1, \"marks\": 2, \"q_num\": \"Q1\"}, {\"q_id\": 2, \"marks\": 2, \"q_num\": \"Q2\"}, {\"q_id\": 3, \"marks\": 2, \"q_num\": \"Q3\"}, {\"q_id\": 4, \"marks\": 2, \"q_num\": \"Q4\"}, {\"q_id\": 5, \"marks\": 2, \"q_num\": \"Q5\"}, {\"q_id\": 8, \"marks\": 8, \"q_num\": \"Q6\"}, {\"q_id\": 9, \"marks\": 8, \"q_num\": \"Q7\"}]',1,'2026-12-02 03:59:06'),(2,3,1,'approved','HOD approved v1','{\"paper_code\": \"EX-CS303-2026-CIA1-V1\", \"total_marks\": 26}','{\"note\": \"OS Mid-Term v1 approved snapshot\"}',1,'2026-12-02 03:59:06');
/*!40000 ALTER TABLE `exam_paper_revisions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `exam_papers`
--

DROP TABLE IF EXISTS `exam_papers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `exam_papers` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `root_paper_id` int unsigned DEFAULT NULL,
  `parent_paper_id` int unsigned DEFAULT NULL,
  `paper_code` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `course_id` int unsigned NOT NULL,
  `title` varchar(180) COLLATE utf8mb4_unicode_ci NOT NULL,
  `exam_date` date NOT NULL,
  `duration_minutes` smallint unsigned NOT NULL DEFAULT '180',
  `total_marks` decimal(6,2) NOT NULL,
  `part_a_count` tinyint unsigned NOT NULL DEFAULT '10',
  `part_b_count` tinyint unsigned NOT NULL DEFAULT '5',
  `blueprint_config` json NOT NULL,
  `instructions` text COLLATE utf8mb4_unicode_ci,
  `status` enum('draft','submitted','approved','rejected','locked','published','superseded') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `version_number` smallint unsigned NOT NULL DEFAULT '1',
  `is_latest_version` tinyint(1) NOT NULL DEFAULT '1',
  `revision_reason` text COLLATE utf8mb4_unicode_ci,
  `created_by` int unsigned NOT NULL,
  `approved_by` int unsigned DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `locked_by` int unsigned DEFAULT NULL,
  `locked_at` datetime DEFAULT NULL,
  `published_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ep_paper_code` (`paper_code`),
  KEY `idx_ep_course_status` (`course_id`,`status`,`is_latest_version`),
  KEY `idx_ep_root_ver` (`root_paper_id`,`version_number`),
  KEY `fk_ep_parent` (`parent_paper_id`),
  KEY `fk_ep_created_by` (`created_by`),
  KEY `fk_ep_approved_by` (`approved_by`),
  KEY `fk_ep_locked_by` (`locked_by`),
  CONSTRAINT `fk_ep_approved_by` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_ep_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_ep_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_ep_locked_by` FOREIGN KEY (`locked_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_ep_parent` FOREIGN KEY (`parent_paper_id`) REFERENCES `exam_papers` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_ep_root` FOREIGN KEY (`root_paper_id`) REFERENCES `exam_papers` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `exam_papers`
--

LOCK TABLES `exam_papers` WRITE;
/*!40000 ALTER TABLE `exam_papers` DISABLE KEYS */;
INSERT INTO `exam_papers` VALUES (1,1,NULL,'EX-CS301-2026-CIA1-V1',1,'CS301 CIA-1 Internal Assessment','2026-10-15',90,26.00,5,2,'{\"difficulty\": {\"easy\": 4, \"hard\": 8, \"medium\": 14}, \"part_a_count\": 5, \"part_b_count\": 2, \"unit_targets\": {\"1\": 10, \"2\": 4, \"3\": 10, \"4\": 2, \"5\": 0}, \"bloom_targets\": {\"L2\": 4, \"L3\": 12, \"L4\": 10}}','Answer all Part A MCQs and both Part B descriptive questions.','published',1,1,NULL,3,1,'2026-10-10 11:00:00',3,'2026-10-11 09:30:00','2026-10-11 09:35:00','2026-12-02 03:59:06','2026-12-02 03:59:06'),(2,2,NULL,'EX-CS302-2026-CIA1-V1',2,'CS302 DBMS Mid-Term Examination','2026-12-10',90,26.00,5,2,'{\"part_a_count\": 5, \"part_b_count\": 2}','All questions are compulsory.','submitted',1,1,NULL,3,NULL,NULL,NULL,NULL,NULL,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(3,3,NULL,'EX-CS303-2026-CIA1-V1',3,'CS303 Operating Systems Mid-Term','2026-12-12',90,26.00,5,2,'{\"part_a_count\": 5, \"part_b_count\": 2}','Draw Gantt charts and memory frame tables neatly.','approved',1,1,NULL,3,1,'2026-12-01 14:20:00',NULL,NULL,NULL,'2026-12-02 03:59:06','2026-12-02 03:59:06');
/*!40000 ALTER TABLE `exam_papers` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `indirect_attainment`
--

DROP TABLE IF EXISTS `indirect_attainment`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `indirect_attainment` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `course_id` int unsigned NOT NULL,
  `co_id` int unsigned NOT NULL,
  `academic_year` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `survey_responses_count` int unsigned NOT NULL DEFAULT '0',
  `indirect_attainment_pct` decimal(5,2) NOT NULL,
  `remarks` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `recorded_by` int unsigned NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_indirect_co_year` (`course_id`,`co_id`,`academic_year`),
  KEY `fk_ind_co` (`co_id`),
  KEY `fk_ind_recorded_by` (`recorded_by`),
  CONSTRAINT `fk_ind_co` FOREIGN KEY (`co_id`) REFERENCES `course_outcomes` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_ind_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_ind_recorded_by` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `chk_ind_pct` CHECK ((`indirect_attainment_pct` between 0 and 100))
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `indirect_attainment`
--

LOCK TABLES `indirect_attainment` WRITE;
/*!40000 ALTER TABLE `indirect_attainment` DISABLE KEYS */;
INSERT INTO `indirect_attainment` VALUES (1,1,1,'2026-27',42,78.00,'Course exit survey',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(2,1,2,'2026-27',42,74.00,'Course exit survey',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(3,1,3,'2026-27',42,62.00,'Course exit survey',4,'2026-12-02 03:59:06','2026-12-02 03:59:06');
/*!40000 ALTER TABLE `indirect_attainment` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `notifications`
--

DROP TABLE IF EXISTS `notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `notifications` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL,
  `title` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `message` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `category` enum('info','warning','success','action_required') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'info',
  `link_url` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_notif_user_read` (`user_id`,`is_read`,`created_at`),
  CONSTRAINT `fk_notif_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `notifications`
--

LOCK TABLES `notifications` WRITE;
/*!40000 ALTER TABLE `notifications` DISABLE KEYS */;
INSERT INTO `notifications` VALUES (1,1,'Exam Paper Awaiting Review','CS302 DBMS Mid-Term Examination (v1) has been submitted for approval.','action_required','hod/paper_approvals.php',0,'2026-12-02 03:59:06'),(2,4,'Weak CO Alert: CS301 CO3','CS301 CO3 attainment (50.00%) is below target (60.00%). Remedial plans active.','warning','faculty/remedial_plan.php',0,'2026-12-02 03:59:06'),(3,9,'Remedial Task Assigned','Dr. Priya Sharma assigned \"Tree Traversal & Balanced BST Remediation\" for CS301 CO3.','action_required','student/remedial_tasks.php',0,'2026-12-02 03:59:06');
/*!40000 ALTER TABLE `notifications` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `obe_settings`
--

DROP TABLE IF EXISTS `obe_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `obe_settings` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `setting_scope` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'institutional',
  `default_student_pass_threshold_pct` decimal(5,2) NOT NULL DEFAULT '50.00',
  `default_co_target_pct` decimal(5,2) NOT NULL DEFAULT '60.00',
  `default_direct_weight_pct` decimal(5,2) NOT NULL DEFAULT '80.00',
  `default_indirect_weight_pct` decimal(5,2) NOT NULL DEFAULT '20.00',
  `level_3_min_pct` decimal(5,2) NOT NULL DEFAULT '70.00',
  `level_2_min_pct` decimal(5,2) NOT NULL DEFAULT '60.00',
  `level_1_min_pct` decimal(5,2) NOT NULL DEFAULT '50.00',
  `absent_policy` enum('exclude','count_not_attained') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'exclude',
  `updated_by` int unsigned DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_obe_setting_scope` (`setting_scope`),
  KEY `idx_obe_updated_by` (`updated_by`),
  CONSTRAINT `fk_obe_settings_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `chk_obe_levels` CHECK (((`level_1_min_pct` < `level_2_min_pct`) and (`level_2_min_pct` < `level_3_min_pct`))),
  CONSTRAINT `chk_obe_weights` CHECK (((`default_direct_weight_pct` >= 0) and (`default_indirect_weight_pct` >= 0) and ((`default_direct_weight_pct` + `default_indirect_weight_pct`) > 0)))
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `obe_settings`
--

LOCK TABLES `obe_settings` WRITE;
/*!40000 ALTER TABLE `obe_settings` DISABLE KEYS */;
INSERT INTO `obe_settings` VALUES (1,'institutional',50.00,60.00,80.00,20.00,70.00,60.00,50.00,'exclude',1,'2026-12-02 03:59:06');
/*!40000 ALTER TABLE `obe_settings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `paper_approvals`
--

DROP TABLE IF EXISTS `paper_approvals`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `paper_approvals` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `exam_paper_id` int unsigned NOT NULL,
  `version_number` smallint unsigned NOT NULL,
  `reviewer_id` int unsigned NOT NULL,
  `from_status` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `to_status` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `action` enum('submitted','resubmitted','approved','rejected','correction_requested','revision_created','locked','published') COLLATE utf8mb4_unicode_ci NOT NULL,
  `reason_code` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `comments` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_pa_paper_time` (`exam_paper_id`,`created_at`),
  KEY `fk_pa_reviewer` (`reviewer_id`),
  CONSTRAINT `fk_pa_paper` FOREIGN KEY (`exam_paper_id`) REFERENCES `exam_papers` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_pa_reviewer` FOREIGN KEY (`reviewer_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `chk_pa_reason_required` CHECK (((`action` not in (_utf8mb4'rejected',_utf8mb4'correction_requested',_utf8mb4'resubmitted',_utf8mb4'revision_created')) or (char_length(trim(`comments`)) > 0)))
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `paper_approvals`
--

LOCK TABLES `paper_approvals` WRITE;
/*!40000 ALTER TABLE `paper_approvals` DISABLE KEYS */;
INSERT INTO `paper_approvals` VALUES (1,1,1,3,'draft','submitted','submitted',NULL,'Initial balanced blueprint submitted for HOD review.','2026-12-02 03:59:06'),(2,1,1,1,'submitted','approved','approved',NULL,'CO coverage and Bloom levels verified against syllabus.','2026-12-02 03:59:06'),(3,1,1,3,'approved','locked','locked',NULL,'Paper locked for printing and distribution.','2026-12-02 03:59:06'),(4,1,1,3,'locked','published','published',NULL,'Examination completed; paper linked for marks upload.','2026-12-02 03:59:06'),(5,2,1,3,'draft','submitted','submitted',NULL,'Submitted DBMS mid-term paper for HOD review.','2026-12-02 03:59:06'),(6,3,1,3,'draft','submitted','submitted',NULL,'Submitted OS mid-term paper for HOD review.','2026-12-02 03:59:06'),(7,3,1,1,'submitted','approved','approved',NULL,'Approved for Exam Cell locking.','2026-12-02 03:59:06');
/*!40000 ALTER TABLE `paper_approvals` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `program_outcomes`
--

DROP TABLE IF EXISTS `program_outcomes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `program_outcomes` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `po_code` varchar(15) COLLATE utf8mb4_unicode_ci NOT NULL,
  `title` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `category` enum('PO','PSO') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'PO',
  `target_attainment_pct` decimal(5,2) NOT NULL DEFAULT '60.00',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` int unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_po_code` (`po_code`),
  KEY `idx_po_active` (`is_active`),
  KEY `fk_po_created_by` (`created_by`),
  CONSTRAINT `fk_po_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `program_outcomes`
--

LOCK TABLES `program_outcomes` WRITE;
/*!40000 ALTER TABLE `program_outcomes` DISABLE KEYS */;
INSERT INTO `program_outcomes` VALUES (1,'PO1','Engineering Knowledge','Apply knowledge of mathematics, science, engineering fundamentals, and computing specialization to solve complex engineering problems.','PO',65.00,1,1,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(2,'PO2','Problem Analysis','Identify, formulate, review research literature, and analyze complex engineering problems reaching substantiated conclusions.','PO',65.00,1,1,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(3,'PO3','Design / Development of Solutions','Design solutions for complex engineering problems and design system components or processes with societal and environmental awareness.','PO',60.00,1,1,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(4,'PO4','Conduct Investigations','Use research-based knowledge and methods including design of experiments, data analysis, and synthesis to provide valid conclusions.','PO',60.00,1,1,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(5,'PO5','Modern Tool Usage','Create, select, and apply appropriate techniques, resources, and modern engineering and IT tools with an understanding of limitations.','PO',60.00,1,1,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(6,'PO6','Engineer and Society','Apply reasoning informed by contextual knowledge to assess societal, health, safety, legal, and cultural responsibilities.','PO',55.00,1,1,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(7,'PO7','Environment and Sustainability','Understand the impact of professional engineering solutions in societal and environmental contexts and demonstrate sustainable development.','PO',55.00,1,1,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(8,'PO8','Ethics','Apply ethical principles and commit to professional ethics and responsibilities and norms of engineering practice.','PO',60.00,1,1,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(9,'PO9','Individual and Team Work','Function effectively as an individual and as a member or leader in diverse teams and multidisciplinary settings.','PO',60.00,1,1,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(10,'PO10','Communication','Communicate effectively on complex engineering activities with the engineering community and society at large.','PO',60.00,1,1,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(11,'PO11','Project Management & Finance','Demonstrate knowledge and understanding of engineering and management principles to manage projects in multidisciplinary environments.','PO',55.00,1,1,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(12,'PO12','Life-long Learning','Recognize the need for, and have the preparation and ability to engage in independent and life-long learning.','PO',60.00,1,1,'2026-12-02 03:59:06','2026-12-02 03:59:06');
/*!40000 ALTER TABLE `program_outcomes` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `question_bank`
--

DROP TABLE IF EXISTS `question_bank`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `question_bank` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `course_id` int unsigned NOT NULL,
  `unit_id` int unsigned NOT NULL,
  `primary_co_id` int unsigned NOT NULL,
  `question_type` enum('mcq','descriptive') COLLATE utf8mb4_unicode_ci NOT NULL,
  `pool_type` enum('exam','practice') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'practice',
  `bloom_level` enum('L1','L2','L3','L4','L5','L6') COLLATE utf8mb4_unicode_ci NOT NULL,
  `difficulty` enum('easy','medium','hard') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'medium',
  `marks` decimal(5,2) NOT NULL,
  `question_text` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `option_a` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `option_b` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `option_c` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `option_d` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `correct_option` enum('A','B','C','D') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `explanation` text COLLATE utf8mb4_unicode_ci,
  `descriptive_hints` text COLLATE utf8mb4_unicode_ci,
  `answer_key` text COLLATE utf8mb4_unicode_ci,
  `content_hash` char(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_by` int unsigned NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_qb_filter` (`course_id`,`pool_type`,`unit_id`,`question_type`,`bloom_level`,`difficulty`,`is_active`),
  KEY `idx_qb_hash` (`course_id`,`content_hash`),
  KEY `idx_qb_primary_co` (`primary_co_id`),
  KEY `fk_qb_unit` (`unit_id`),
  KEY `fk_qb_created_by` (`created_by`),
  CONSTRAINT `fk_qb_co` FOREIGN KEY (`primary_co_id`) REFERENCES `course_outcomes` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_qb_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_qb_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_qb_unit` FOREIGN KEY (`unit_id`) REFERENCES `course_units` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `chk_qb_marks` CHECK ((`marks` > 0))
) ENGINE=InnoDB AUTO_INCREMENT=55 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `question_bank`
--

LOCK TABLES `question_bank` WRITE;
/*!40000 ALTER TABLE `question_bank` DISABLE KEYS */;
INSERT INTO `question_bank` VALUES (1,1,1,1,'mcq','exam','L2','easy',2.00,'Which asymptotic notation represents a tight bound on the running time of an algorithm?','Big-O (O)','Big-Omega (Ω)','Big-Theta (Θ)','Little-o (o)','C','Big-Theta bounds both upper and lower growth rates tightly.',NULL,'C - Big-Theta (Θ)','c431c84e0e74520f5b7a02dedb4adddd8d3825041489a42430116d5133341a2d',4,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(2,1,1,1,'mcq','exam','L4','medium',2.00,'What is the worst-case time complexity of binary search on a sorted array of n elements?','O(1)','O(log n)','O(n)','O(n log n)','B','Each comparison halves the remaining search space.',NULL,'B - O(log n)','4f61c684e096f270c6fa600bc6a146444160765fd29d1c174b07832d30a41252',4,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(3,1,2,2,'mcq','exam','L2','easy',2.00,'Which data structure strictly follows Last-In-First-Out (LIFO) order?','Queue','Stack','Circular Buffer','Binary Heap','B','Push and pop occur at the top of the stack.',NULL,'B - Stack','78dfc5abb8b717524167ffb2393307e50d773cb3cf9f44ae6111ba1c2d88b905',4,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(4,1,2,2,'mcq','exam','L3','medium',2.00,'In a circular array queue of capacity N using one empty slot convention, when is the queue full?','(rear + 1) % N == front','rear == front','rear == N - 1','front == -1','A','Advancing rear wraps around to meet front when one slot separates full from empty.',NULL,'A - (rear + 1) % N == front','7c1f224b235a972aae5500129b065849bdf7218d2fabebfa37d30f812012bdaf',4,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(5,1,3,3,'mcq','exam','L3','medium',2.00,'Which traversal of a Binary Search Tree yields keys in ascending sorted order?','Preorder','Inorder','Postorder','Level-order','B','Inorder visits Left, Root, Right.',NULL,'B - Inorder','1061829870eff9772afd7ea749855aeff1066cecc92ba5f66f5b1fc2edc05ba6',4,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(6,1,4,4,'mcq','exam','L3','medium',2.00,'Which data structure is primarily used to implement Breadth-First Search (BFS) on a graph?','Stack','Queue','Priority Queue','Disjoint Set','B','BFS explores vertices level-by-level using FIFO queue.',NULL,'B - Queue','a2bf1bef494ebf6822975988eaa46978906dee770aa33041d4381c1d0a3c5c26',4,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(7,1,5,5,'mcq','exam','L4','hard',2.00,'Which sorting algorithm guarantees O(n log n) time complexity in the worst case without extra O(n) auxiliary array?','Merge Sort','Quick Sort','Heap Sort','Insertion Sort','C','Heap Sort runs in-place in O(n log n) worst-case time.',NULL,'C - Heap Sort','f937d82ed1ea1be610648f2d361edd7694f0e1f520b3a7b4154a9a6e1721a8c1',4,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(8,1,1,1,'descriptive','exam','L4','medium',8.00,'Analyze the time complexity of recursive Merge Sort using a recurrence relation and the Master Theorem.',NULL,NULL,NULL,NULL,NULL,NULL,'Write T(n) = 2T(n/2) + cn and match Case 2 of Master Theorem.','T(n) = 2T(n/2) + Θ(n), a=2, b=2, log_b(a)=1, Case 2 gives Θ(n log n).','b81d0d656f34002ff7c8468fa47801934c5a09609e954d98dd6ef4a603e920a7',4,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(9,1,3,3,'descriptive','exam','L3','hard',8.00,'Construct an AVL tree by inserting keys 30, 20, 40, 10, 25, 5 in sequence and show every rotation.',NULL,NULL,NULL,NULL,NULL,NULL,'Track balance factors after each insertion and perform LL rotation at 30.','Final AVL root is 20 with left subtree (10->5) and right subtree (30->25,40) after LL rotation.','bb7183cce9fc2f5d013f9364cbb0078f3b7d5943d2dcaf6e55af1cddf92282ce',4,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(10,1,1,1,'mcq','practice','L1','easy',1.00,'What is the space complexity of iterative linear search on an array of n integers?','O(1)','O(log n)','O(n)','O(n^2)','A','Only loop index variables of constant size are used.',NULL,NULL,'86589c3d329b41fb48a80b42f409c53b64328abd666b1d9f90f009e5d2031dc1',4,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(11,1,2,2,'mcq','practice','L3','medium',2.00,'What is the postfix form of the infix expression (A + B) * C?','AB+C*','ABC+*','+AB*C','AB*C+','A','Parenthesized A+B converts to AB+, then multiplies by C.',NULL,NULL,'84f005fa2ba76a4932a457d3d1f5874c997f780aba7d303d498ee008542fd561',4,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(12,1,2,2,'mcq','practice','L2','easy',1.00,'Deleting the first node of a singly linked list with a head pointer takes what time?','O(1)','O(log n)','O(n)','O(n^2)','A','Updating head = head->next is constant time.',NULL,NULL,'2146ed9d5b0089fadeddcdd496e7629fe38b6fd91b3b8b98e842291490f03592',4,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(13,1,3,3,'mcq','practice','L2','medium',2.00,'What is the maximum number of nodes in a binary tree of height h (root at height 0)?','2^h','2^(h+1) - 1','2^h - 1','h^2','B','Geometric sum 1 + 2 + ... + 2^h equals 2^(h+1) - 1.',NULL,NULL,'db898bf1fd779ad9764585cd9589de2ef7a308fd8d3347dbed75aac9de7b6520',4,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(14,1,4,4,'mcq','practice','L4','medium',2.00,'Dijkstra shortest-path algorithm fails to guarantee optimality when the graph contains:','Cycles','Disconnected components','Negative edge weights','Self-loops of positive weight','C','Greedy relaxation assumes path weights never decrease when adding edges.',NULL,NULL,'a3b80c2d7a836a7375cd8247dbcf48f5bfaae6df834f722b0073cc7d440e4004',4,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(15,1,5,5,'mcq','practice','L3','medium',2.00,'Which collision resolution technique stores colliding keys in linked lists per bucket?','Linear probing','Quadratic probing','Separate chaining','Double hashing','C','Separate chaining maintains a linked list/chain at each hash slot.',NULL,NULL,'b54f6cd2d2d9fe0325582f662301bc02a0063f57c7b9caaa0a543371a637c885',4,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(16,1,4,4,'descriptive','practice','L4','medium',5.00,'Compare Kruskal and Prim algorithms for finding a Minimum Spanning Tree on dense vs sparse graphs.',NULL,NULL,NULL,NULL,NULL,NULL,'Step 1: State time complexities with binary heap vs Union-Find. Step 2: Contrast edge sorting vs vertex growing.',NULL,'a8650934e91a276d68591dc314bc1670c8b564853d66a9b51194ffe0a62f7179',4,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(17,1,5,5,'descriptive','practice','L5','hard',5.00,'Explain why QuickSort worst-case O(n^2) occurs and how randomized pivoting mitigates it.',NULL,NULL,NULL,NULL,NULL,NULL,'Step 1: Show unbalanced partitions on sorted inputs. Step 2: Explain expected O(n log n) under random pivot.',NULL,'f258210df495b0c561b5bdcabc78895122d7590e94e2e1f5b2bc145f44aa470f',4,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(18,1,3,3,'descriptive','practice','L3','medium',5.00,'Trace the deletion of a node with two children from a Binary Search Tree.',NULL,NULL,NULL,NULL,NULL,NULL,'Step 1: Locate inorder successor or predecessor. Step 2: Copy key and recursively delete the successor.',NULL,'aca20e572462204b252c9c7a85de8a38b46962d0407a86d6f5a9113ab4b51cc6',4,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(19,2,6,6,'mcq','exam','L2','easy',2.00,'In an ER diagram, what does a double oval represent?','Key attribute','Derived attribute','Multivalued attribute','Composite attribute','C','Double ovals denote attributes that can hold multiple values for one entity.',NULL,'C - Multivalued attribute','dede86256c943ffd55b79191f7b91093510bba57adacfaf1e12b7a8af43a150c',5,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(20,2,7,7,'mcq','exam','L3','medium',2.00,'Which SQL clause filters grouped rows after aggregation?','WHERE','HAVING','GROUP BY','ORDER BY','B','HAVING filters aggregated groups while WHERE filters individual rows.',NULL,'B - HAVING','5d6b0db3164939f989032c47c5ea4ebb98425e56e39e5bcbc717e02eafc512f4',5,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(21,2,8,8,'mcq','exam','L4','medium',2.00,'A relation in 2NF is in 3NF if it contains no:','Partial dependencies','Transitive dependencies of non-prime attributes on candidate keys','Multivalued dependencies','Composite keys','B','3NF eliminates transitive functional dependencies of non-prime attributes.',NULL,'B - Transitive dependencies','9f8016139f2f951504561fda4eac7328796df2b9586947b6f90256c9154c1ed4',5,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(22,2,8,8,'mcq','exam','L4','hard',2.00,'Every relation in BCNF is guaranteed to be in:','3NF only','4NF','3NF, 2NF, and 1NF','5NF','C','BCNF is strictly stronger than 3NF, 2NF, and 1NF.',NULL,'C - 3NF, 2NF, and 1NF','ccc37655c2efcece2b11ef0ffa18b1430741c5488de6c9a906abd437eb9ca9ad',5,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(23,2,9,9,'mcq','exam','L2','easy',2.00,'Which ACID property guarantees that committed transaction effects survive system crashes?','Atomicity','Consistency','Isolation','Durability','D','Durability ensures committed changes persist via logs/stable storage.',NULL,'D - Durability','e3739fa7e0792c2f8dd3285dcd7a98664456c28748bf1486fdcc2562130719cd',5,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(24,2,9,9,'mcq','exam','L4','medium',2.00,'Which locking protocol guarantees conflict serializability without cascading aborts?','Basic 2PL','Strict 2PL','Timestamp ordering','Shared-only locking','B','Strict 2PL holds all exclusive locks until commit or abort.',NULL,'B - Strict 2PL','6b41a7f9fbca8cc9db03a5b723d27f5cad7bcd2660daed69179bc65f5aa9e257',5,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(25,2,10,10,'mcq','exam','L3','medium',2.00,'In a B+ Tree index, where are all data record pointers stored?','Internal nodes only','Root node only','Leaf nodes only','All levels equally','C','B+ Trees store record pointers exclusively in linked leaf nodes.',NULL,'C - Leaf nodes only','3c0f949522930d909ef484916df8f5ce4ebcd2d0e64b8d3c273ad26c77357893',5,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(26,2,8,8,'descriptive','exam','L4','hard',8.00,'Given R(A,B,C,D,E) with FDs A->BC, CD->E, B->D, E->A, find all candidate keys and decompose into BCNF.',NULL,NULL,NULL,NULL,NULL,NULL,'Compute attribute closures A+, B+, CD+, E+ to identify candidate keys.','Candidate keys: A, E, CD, BC; check superkeys for each FD and decompose cleanly.','7191044bf96b273431610f9b8e96aca90dc9084e90a199d8047156b1823f4fe8',5,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(27,2,9,9,'descriptive','exam','L4','medium',8.00,'Explain conflict serializability with a precedence graph and give an example of a non-serializable schedule.',NULL,NULL,NULL,NULL,NULL,NULL,'Define conflicting operations (R-W, W-R, W-W) and cycle detection in precedence graph.','Cycle in precedence graph implies schedule is not conflict serializable.','f493be82de5b7c5ee027a9de3f1f2cbee47e6ad8c613163a3dac5f7a30c85b54',5,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(28,2,6,6,'mcq','practice','L2','easy',1.00,'A weak entity set in an ER model is identified by:','Its own primary key alone','A partial key combined with its identifying owner entity key','A foreign key to all tables','A derived attribute','B','Weak entities rely on owner entities through identifying relationships.',NULL,NULL,'dec37bdf66289782cb1a2df43eb10511a0d1e4aa499832df6e8407ad6dd55a58',5,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(29,2,7,7,'mcq','practice','L3','medium',2.00,'Which SQL command removes all rows from a table without logging individual row deletions in most DBMS?','DELETE','DROP','TRUNCATE','REMOVE','C','TRUNCATE deallocates table data pages while preserving table structure.',NULL,NULL,'b05b673e9a6a4164f6357350091786a8c0c2ebdce0185396a380b90b883473e8',5,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(30,2,7,7,'mcq','practice','L3','medium',2.00,'Which JOIN returns all rows from the left table and matched rows from the right table?','INNER JOIN','LEFT OUTER JOIN','RIGHT OUTER JOIN','CROSS JOIN','B','LEFT OUTER JOIN retains unmatched left-side tuples with NULLs.',NULL,NULL,'3f9face8fbca1390dd0048f7c7bb81262d102f756b2b570a2596a5a60cec8a31',5,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(31,2,8,8,'mcq','practice','L4','medium',2.00,'Decomposition of R into R1 and R2 is lossless-join if R1 ∩ R2 is a superkey of:','Neither R1 nor R2','At least one of R1 or R2','Both R1 and R2','An external relation','B','Heath theorem requires common attributes to functionally determine R1 or R2.',NULL,NULL,'79d23b59c0490d24ab735e74bf4a38e2d369c1bdb011d43f0f321389eb6801db',5,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(32,2,9,9,'mcq','practice','L2','easy',1.00,'Dirty read occurs when a transaction reads data written by:','A committed transaction','An uncommitted concurrent transaction','A read-only query','A checkpoint process','B','Reading uncommitted data risks inconsistency if the writer aborts.',NULL,NULL,'116b1c4cbf32b14c974f592cad5f9e2941ba807bd826e68ee9c9da7a4aed97c4',5,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(33,2,10,10,'mcq','practice','L5','hard',2.00,'Why are B+ Trees preferred over hash indexes for range queries like WHERE salary BETWEEN 40000 AND 70000?','Hash indexes cannot index integers','B+ Tree leaf nodes are linked in sorted order','Hash indexes require O(n) lookup','B+ Trees avoid disk I/O completely','B','Sequential leaf pointers make range scans efficient in B+ Trees.',NULL,NULL,'4072a6ef3adda02274787d1098fb3368e15b219f7e103530472cb48e144f78c6',5,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(34,2,6,6,'descriptive','practice','L3','medium',5.00,'Explain the steps to convert a many-to-many (M:N) ER relationship into relational tables.',NULL,NULL,NULL,NULL,NULL,NULL,'Step 1: Create junction table. Step 2: Include primary keys of both entities as composite PK + FKs.',NULL,'72811c6e8ce76076a0c838bfc05e41daeceefa90f3556a9820e5b66793657445',5,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(35,2,7,7,'descriptive','practice','L3','medium',5.00,'Differentiate between correlated and uncorrelated SQL subqueries with examples.',NULL,NULL,NULL,NULL,NULL,NULL,'Step 1: Note whether inner query references outer row. Step 2: Compare execution frequency.',NULL,'1aa4d0914089348a2308767976e79ce914a8d2287f4d46edc95d363b9cb8db2d',5,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(36,2,10,10,'descriptive','practice','L5','hard',5.00,'Discuss how join ordering and index selection impact cost-based query optimization.',NULL,NULL,NULL,NULL,NULL,NULL,'Step 1: Explain intermediate result size reduction. Step 2: Compare nested-loop vs hash/merge join.',NULL,'9233a20bf5037bb8a6627ed3dd4407d3934f3a8bf9ef66f94e2001fb5e9fee08',5,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(37,3,11,11,'mcq','exam','L2','easy',2.00,'Which component of the OS stores register values, program counter, and scheduling state for a process?','FAT','Process Control Block (PCB)','TLB','Inode','B','PCB holds complete context needed for process switching.',NULL,'B - PCB','719ff6fb5721efc1df04a91fedd53bf01a51b38bf7b8274e4468d736011607a5',4,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(38,3,12,12,'mcq','exam','L3','medium',2.00,'Which CPU scheduling algorithm can suffer from the convoy effect when a CPU-bound process arrives first?','Round Robin','FCFS','SRTF','Multilevel Feedback Queue','B','Short I/O-bound jobs wait behind one long CPU burst in FCFS.',NULL,'B - FCFS','779a1f1d5fc7153793a518401bb249af9cb8577907a0f705dfec2dafaef3d2fe',4,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(39,3,12,12,'mcq','exam','L3','medium',2.00,'Which semaphore operation decrements the semaphore value and blocks the process if the result is negative?','signal()','wait()','post()','yield()','B','wait() / P() acquires a resource or blocks when unavailable.',NULL,'B - wait()','adb48ed97f56a2c88560a4b7ff8dcf8ba076677801116b423be77a2414994d1c',4,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(40,3,13,13,'mcq','exam','L2','easy',2.00,'Which of the following is NOT one of the four Coffman conditions for deadlock?','Mutual exclusion','Hold and wait','Preemption','Circular wait','C','No preemption (not preemption) is required for deadlock.',NULL,'C - Preemption','ea74a31af2224b7db561a07cade84f754c7f0f597db738189a1b3f7cb7157425',4,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(41,3,13,13,'mcq','exam','L4','hard',2.00,'In Banker algorithm, a system is in a safe state if:','At least one safe execution sequence exists','All processes hold maximum resources','No process waits for I/O','CPU utilization exceeds 90%','A','Existence of a safe sequence guarantees deadlock avoidance.',NULL,'A - Safe sequence exists','cf5ed50442cec1014e3b69adee5d9ee818b8d797332d15f09991b88cf5897737',4,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(42,3,14,14,'mcq','exam','L4','medium',2.00,'Which page replacement algorithm suffers from Belady anomaly?','LRU','Optimal','FIFO','LFU','C','Increasing frames can increase page faults under FIFO.',NULL,'C - FIFO','4711a604fc31e14416923aefe72e6b22f128b3beb45b70fa39faa1bbab6c008f',4,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(43,3,15,15,'mcq','exam','L3','medium',2.00,'Which disk scheduling algorithm moves the arm in one direction servicing requests and jumps back without servicing on return?','SCAN','C-SCAN','SSTF','FCFS','B','C-SCAN provides uniform wait times by servicing in one sweep direction.',NULL,'B - C-SCAN','9e239b63077847e28daaa353f9d9b82d1ee18c731d9f7f7352a6a2fba8fb5445',4,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(44,3,12,12,'descriptive','exam','L3','medium',8.00,'Compute average waiting time and turnaround time for processes P1(0,7), P2(2,4), P3(4,1), P4(5,4) using Preemptive SJF (SRTF).',NULL,NULL,NULL,NULL,NULL,NULL,'Draw Gantt chart at arrival times t=0, 2, 4, 5 and compute completion times.','Gantt: P1(0-2), P2(2-4), P3(4-5), P2(5-7), P4(7-11), P1(11-16); Avg WT = 3.0 ms.','8592e93dcfc640ddbb7b54ab2fca4115d3e5f9d00bd6c125843342c59bf4f6f5',4,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(45,3,14,14,'descriptive','exam','L5','hard',8.00,'Calculate page faults for reference string 7,0,1,2,0,3,0,4,2,3,0,3,2 with 3 frames using FIFO and LRU.',NULL,NULL,NULL,NULL,NULL,NULL,'Simulate 3-frame memory state step-by-step for both FIFO and LRU.','FIFO yields 15 page faults (or 12 for 13 refs); LRU yields fewer faults via recency tracking.','21a54ba81d0443278fd130fe349215281bad3765276daade501c58ed96875402',4,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(46,3,11,11,'mcq','practice','L1','easy',1.00,'A thread shares which of the following with other threads of the same process?','Stack','Program Counter','Registers','Code and Heap memory','D','Threads share address space (code, data, heap) while keeping private stacks/registers.',NULL,NULL,'09e6ab2ff7cfb9435c103695f5a6a1326944b07c684438032d7d958eb7af25a7',4,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(47,3,12,12,'mcq','practice','L3','medium',2.00,'Round Robin scheduling approaches FCFS when:','Time quantum approaches zero','Time quantum becomes very large','Context switch time is zero','All processes have equal priority','B','If quantum exceeds max CPU burst, every job finishes in one turn like FCFS.',NULL,NULL,'3671fee7132c8cf72e7291b5ab7cf2bedb28f02d9010389e93c1e3e9be8462ba',4,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(48,3,13,13,'mcq','practice','L3','medium',2.00,'Numbering resources and requiring processes to request them in increasing order breaks which deadlock condition?','Mutual exclusion','Hold and wait','No preemption','Circular wait','D','Total ordering prevents cycles in the resource wait graph.',NULL,NULL,'51192bbebdfee569e3410e6d8d08de950eb7a782489534c7ebf6dc9014e6d077',4,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(49,3,14,14,'mcq','practice','L3','medium',2.00,'A Translation Lookaside Buffer (TLB) is used to:','Store swapped-out pages on disk','Cache recent virtual-to-physical page translations','Schedule CPU threads','Manage disk free blocks','B','TLB speeds up address translation in hardware.',NULL,NULL,'dd6b6589cf7ccffd1b9a5b841425e2d9b8ce23782a09298781492357f7641f9e',4,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(50,3,14,14,'mcq','practice','L4','medium',2.00,'Internal fragmentation occurs predominantly in:','Variable partitioning','Paging (last page of a process)','Pure segmentation','Linked allocation','B','Unused space inside a fixed-size allocated page frame is internal fragmentation.',NULL,NULL,'c696aeec5c95b3fc2d1afef9fe922ad0ab53cc0043361ebdfad8260de9fb97b1',4,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(51,3,15,15,'mcq','practice','L2','easy',1.00,'Which file allocation method eliminates external fragmentation and supports fast direct access via an index block?','Contiguous allocation','Linked allocation','Indexed allocation','Sequential tape','C','Indexed allocation stores all block pointers in an index block.',NULL,NULL,'c29e9eae1d70a7e9563e3ff7c7e225b2bb7f072bc866987b4c390569079c58b4',4,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(52,3,11,11,'descriptive','practice','L2','easy',5.00,'Differentiate between user-level threads and kernel-level threads with trade-offs.',NULL,NULL,NULL,NULL,NULL,NULL,'Step 1: Compare scheduling visibility to OS kernel. Step 2: Mention blocking system calls and overhead.',NULL,'24e7f6652bf449fed7a1f3ec4c4a820706bd8e13c3d3742e3981dbf117230f07',4,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(53,3,13,13,'descriptive','practice','L4','medium',5.00,'Explain how the Dining Philosophers problem illustrates deadlock and starvation, and give a deadlock-free solution.',NULL,NULL,NULL,NULL,NULL,NULL,'Step 1: Show circular wait on forks. Step 2: Asymmetric pickup or monitor solution.',NULL,'5f1c7363047b34337d6a0be980bdecf79cc21bd84fb04470693f747c6a9bfb4c',4,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(54,3,15,15,'descriptive','practice','L3','medium',5.00,'Describe the structure of a UNIX inode and how it supports large files via indirect pointers.',NULL,NULL,NULL,NULL,NULL,NULL,'Step 1: List metadata fields. Step 2: Trace direct, single, double, and triple indirect blocks.',NULL,'f90451194260a66569782c5ea8405dc2977905aa566bd59f634ac827e75a2cf6',4,1,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL);
/*!40000 ALTER TABLE `question_bank` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `question_co_mapping`
--

DROP TABLE IF EXISTS `question_co_mapping`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `question_co_mapping` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `question_id` int unsigned NOT NULL,
  `co_id` int unsigned NOT NULL,
  `weight_pct` decimal(5,2) NOT NULL DEFAULT '100.00',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_q_co` (`question_id`,`co_id`),
  KEY `idx_qcm_co` (`co_id`),
  CONSTRAINT `fk_qcm_co` FOREIGN KEY (`co_id`) REFERENCES `course_outcomes` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_qcm_question` FOREIGN KEY (`question_id`) REFERENCES `question_bank` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `chk_qcm_weight` CHECK (((`weight_pct` > 0) and (`weight_pct` <= 100.00)))
) ENGINE=InnoDB AUTO_INCREMENT=55 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `question_co_mapping`
--

LOCK TABLES `question_co_mapping` WRITE;
/*!40000 ALTER TABLE `question_co_mapping` DISABLE KEYS */;
INSERT INTO `question_co_mapping` VALUES (1,1,1,100.00),(2,2,1,100.00),(3,3,2,100.00),(4,4,2,100.00),(5,5,3,100.00),(6,6,4,100.00),(7,7,5,100.00),(8,8,1,100.00),(9,9,3,100.00),(10,10,1,100.00),(11,11,2,100.00),(12,12,2,100.00),(13,13,3,100.00),(14,14,4,100.00),(15,15,5,100.00),(16,16,4,100.00),(17,17,5,100.00),(18,18,3,100.00),(19,19,6,100.00),(20,20,7,100.00),(21,21,8,100.00),(22,22,8,100.00),(23,23,9,100.00),(24,24,9,100.00),(25,25,10,100.00),(26,26,8,100.00),(27,27,9,100.00),(28,28,6,100.00),(29,29,7,100.00),(30,30,7,100.00),(31,31,8,100.00),(32,32,9,100.00),(33,33,10,100.00),(34,34,6,100.00),(35,35,7,100.00),(36,36,10,100.00),(37,37,11,100.00),(38,38,12,100.00),(39,39,12,100.00),(40,40,13,100.00),(41,41,13,100.00),(42,42,14,100.00),(43,43,15,100.00),(44,44,12,100.00),(45,45,14,100.00),(46,46,11,100.00),(47,47,12,100.00),(48,48,13,100.00),(49,49,14,100.00),(50,50,14,100.00),(51,51,15,100.00),(52,52,11,100.00),(53,53,13,100.00),(54,54,15,100.00);
/*!40000 ALTER TABLE `question_co_mapping` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `remedial_actions`
--

DROP TABLE IF EXISTS `remedial_actions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `remedial_actions` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `course_id` int unsigned NOT NULL,
  `co_id` int unsigned NOT NULL,
  `student_id` int unsigned NOT NULL,
  `assigned_by` int unsigned NOT NULL,
  `title` varchar(180) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `resource_title` varchar(180) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `resource_url` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `baseline_co_pct` decimal(5,2) DEFAULT NULL,
  `post_remedial_co_pct` decimal(5,2) DEFAULT NULL,
  `deadline` date NOT NULL,
  `status` enum('assigned','in_progress','submitted','completed','overdue') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'assigned',
  `student_notes` text COLLATE utf8mb4_unicode_ci,
  `completed_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_rem_student` (`student_id`,`status`),
  KEY `idx_rem_course_co` (`course_id`,`co_id`),
  KEY `fk_rem_co` (`co_id`),
  KEY `fk_rem_assigned_by` (`assigned_by`),
  CONSTRAINT `fk_rem_assigned_by` FOREIGN KEY (`assigned_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_rem_co` FOREIGN KEY (`co_id`) REFERENCES `course_outcomes` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_rem_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_rem_student` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `remedial_actions`
--

LOCK TABLES `remedial_actions` WRITE;
/*!40000 ALTER TABLE `remedial_actions` DISABLE KEYS */;
INSERT INTO `remedial_actions` VALUES (1,1,3,8,4,'AVL Tree Rotation & BST Practice Worksheet','Complete 6 step-by-step AVL insertion and deletion exercises and submit balance factor tables.','AVL Rotations Visual Guide','https://visualgo.net/en/bst',45.00,NULL,'2026-12-20','in_progress',NULL,NULL,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(2,1,3,9,4,'Tree Traversal & Balanced BST Remediation','Review inorder/preorder reconstruction and solve 5 AVL rotation drills.','MIT OCW Balanced Trees Notes','https://ocw.mit.edu/',20.00,NULL,'2026-12-20','assigned',NULL,NULL,'2026-12-02 03:59:06','2026-12-02 03:59:06');
/*!40000 ALTER TABLE `remedial_actions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `student_courses`
--

DROP TABLE IF EXISTS `student_courses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `student_courses` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `student_id` int unsigned NOT NULL,
  `course_id` int unsigned NOT NULL,
  `academic_year` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('enrolled','completed','dropped') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'enrolled',
  `enrolled_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_student_course_year` (`student_id`,`course_id`,`academic_year`),
  KEY `idx_sc_course` (`course_id`),
  CONSTRAINT `fk_sc_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_sc_student` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=16 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `student_courses`
--

LOCK TABLES `student_courses` WRITE;
/*!40000 ALTER TABLE `student_courses` DISABLE KEYS */;
INSERT INTO `student_courses` VALUES (1,6,1,'2026-27','enrolled','2026-12-02 03:59:06'),(2,7,1,'2026-27','enrolled','2026-12-02 03:59:06'),(3,8,1,'2026-27','enrolled','2026-12-02 03:59:06'),(4,9,1,'2026-27','enrolled','2026-12-02 03:59:06'),(5,10,1,'2026-27','enrolled','2026-12-02 03:59:06'),(6,6,2,'2026-27','enrolled','2026-12-02 03:59:06'),(7,7,2,'2026-27','enrolled','2026-12-02 03:59:06'),(8,8,2,'2026-27','enrolled','2026-12-02 03:59:06'),(9,9,2,'2026-27','enrolled','2026-12-02 03:59:06'),(10,10,2,'2026-27','enrolled','2026-12-02 03:59:06'),(11,6,3,'2026-27','enrolled','2026-12-02 03:59:06'),(12,7,3,'2026-27','enrolled','2026-12-02 03:59:06'),(13,8,3,'2026-27','enrolled','2026-12-02 03:59:06'),(14,9,3,'2026-27','enrolled','2026-12-02 03:59:06'),(15,10,3,'2026-27','enrolled','2026-12-02 03:59:06');
/*!40000 ALTER TABLE `student_courses` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `student_practice_attempts`
--

DROP TABLE IF EXISTS `student_practice_attempts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `student_practice_attempts` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `student_id` int unsigned NOT NULL,
  `course_id` int unsigned NOT NULL,
  `unit_id` int unsigned DEFAULT NULL,
  `difficulty_filter` enum('all','easy','medium','hard') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'all',
  `question_type_filter` enum('all','mcq','descriptive') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'all',
  `total_questions` smallint unsigned NOT NULL,
  `mcq_count` smallint unsigned NOT NULL DEFAULT '0',
  `mcq_correct` smallint unsigned NOT NULL DEFAULT '0',
  `total_marks` decimal(6,2) NOT NULL DEFAULT '0.00',
  `scored_marks` decimal(6,2) NOT NULL DEFAULT '0.00',
  `score_pct` decimal(5,2) NOT NULL DEFAULT '0.00',
  `status` enum('in_progress','completed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'in_progress',
  `started_at` datetime NOT NULL,
  `completed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_spa_student_course` (`student_id`,`course_id`,`started_at`),
  KEY `fk_spa_course` (`course_id`),
  KEY `fk_spa_unit` (`unit_id`),
  CONSTRAINT `fk_spa_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_spa_student` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_spa_unit` FOREIGN KEY (`unit_id`) REFERENCES `course_units` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `student_practice_attempts`
--

LOCK TABLES `student_practice_attempts` WRITE;
/*!40000 ALTER TABLE `student_practice_attempts` DISABLE KEYS */;
INSERT INTO `student_practice_attempts` VALUES (1,8,1,3,'all','mcq',2,2,1,3.00,1.00,33.33,'completed','2026-11-28 16:00:00','2026-11-28 16:10:00');
/*!40000 ALTER TABLE `student_practice_attempts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `student_practice_responses`
--

DROP TABLE IF EXISTS `student_practice_responses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `student_practice_responses` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `attempt_id` int unsigned NOT NULL,
  `question_id` int unsigned NOT NULL,
  `selected_option` enum('A','B','C','D') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `descriptive_response` text COLLATE utf8mb4_unicode_ci,
  `is_correct` tinyint(1) DEFAULT NULL,
  `marks_awarded` decimal(5,2) NOT NULL DEFAULT '0.00',
  `answered_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_attempt_q` (`attempt_id`,`question_id`),
  KEY `idx_spr_question` (`question_id`),
  CONSTRAINT `fk_spr_attempt` FOREIGN KEY (`attempt_id`) REFERENCES `student_practice_attempts` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_spr_question` FOREIGN KEY (`question_id`) REFERENCES `question_bank` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `student_practice_responses`
--

LOCK TABLES `student_practice_responses` WRITE;
/*!40000 ALTER TABLE `student_practice_responses` DISABLE KEYS */;
INSERT INTO `student_practice_responses` VALUES (1,1,10,'A',NULL,1,1.00,'2026-12-02 03:59:06'),(2,1,13,'C',NULL,0,0.00,'2026-12-02 03:59:06');
/*!40000 ALTER TABLE `student_practice_responses` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `student_question_marks`
--

DROP TABLE IF EXISTS `student_question_marks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `student_question_marks` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `assessment_id` int unsigned NOT NULL,
  `student_id` int unsigned NOT NULL,
  `exam_paper_question_id` int unsigned DEFAULT NULL,
  `question_id` int unsigned DEFAULT NULL,
  `question_number` varchar(15) COLLATE utf8mb4_unicode_ci NOT NULL,
  `max_marks` decimal(5,2) NOT NULL,
  `marks_obtained` decimal(5,2) DEFAULT NULL,
  `evaluation_status` enum('evaluated','absent','exempted','unevaluated') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'unevaluated',
  `evaluation_source` enum('csv','rubric','manual') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'csv',
  `entered_by` int unsigned NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_sqm_student_q` (`assessment_id`,`student_id`,`question_number`),
  KEY `idx_sqm_student` (`student_id`,`assessment_id`),
  KEY `idx_sqm_epq` (`exam_paper_question_id`),
  KEY `fk_sqm_question` (`question_id`),
  KEY `fk_sqm_entered_by` (`entered_by`),
  CONSTRAINT `fk_sqm_assessment` FOREIGN KEY (`assessment_id`) REFERENCES `assessments` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_sqm_entered_by` FOREIGN KEY (`entered_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_sqm_epq` FOREIGN KEY (`exam_paper_question_id`) REFERENCES `exam_paper_questions` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_sqm_question` FOREIGN KEY (`question_id`) REFERENCES `question_bank` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_sqm_student` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `chk_sqm_marks_status` CHECK ((((`evaluation_status` = _utf8mb4'evaluated') and (`marks_obtained` is not null) and (`marks_obtained` >= 0) and (`marks_obtained` <= `max_marks`)) or ((`evaluation_status` <> _utf8mb4'evaluated') and (`marks_obtained` is null))))
) ENGINE=InnoDB AUTO_INCREMENT=36 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `student_question_marks`
--

LOCK TABLES `student_question_marks` WRITE;
/*!40000 ALTER TABLE `student_question_marks` DISABLE KEYS */;
INSERT INTO `student_question_marks` VALUES (1,1,6,1,1,'Q1',2.00,2.00,'evaluated','csv',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(2,1,6,2,2,'Q2',2.00,2.00,'evaluated','csv',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(3,1,6,3,3,'Q3',2.00,2.00,'evaluated','csv',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(4,1,6,4,4,'Q4',2.00,2.00,'evaluated','csv',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(5,1,6,5,5,'Q5',2.00,2.00,'evaluated','csv',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(6,1,6,6,8,'Q6',8.00,7.00,'evaluated','rubric',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(7,1,6,7,9,'Q7',8.00,6.50,'evaluated','rubric',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(8,1,7,1,1,'Q1',2.00,2.00,'evaluated','csv',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(9,1,7,2,2,'Q2',2.00,2.00,'evaluated','csv',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(10,1,7,3,3,'Q3',2.00,2.00,'evaluated','csv',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(11,1,7,4,4,'Q4',2.00,0.00,'evaluated','csv',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(12,1,7,5,5,'Q5',2.00,2.00,'evaluated','csv',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(13,1,7,6,8,'Q6',8.00,6.50,'evaluated','rubric',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(14,1,7,7,9,'Q7',8.00,7.00,'evaluated','rubric',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(15,1,8,1,1,'Q1',2.00,2.00,'evaluated','csv',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(16,1,8,2,2,'Q2',2.00,0.00,'evaluated','csv',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(17,1,8,3,3,'Q3',2.00,2.00,'evaluated','csv',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(18,1,8,4,4,'Q4',2.00,2.00,'evaluated','csv',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(19,1,8,5,5,'Q5',2.00,0.00,'evaluated','csv',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(20,1,8,6,8,'Q6',8.00,4.50,'evaluated','rubric',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(21,1,8,7,9,'Q7',8.00,2.50,'evaluated','rubric',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(22,1,9,1,1,'Q1',2.00,2.00,'evaluated','csv',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(23,1,9,2,2,'Q2',2.00,2.00,'evaluated','csv',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(24,1,9,3,3,'Q3',2.00,0.00,'evaluated','csv',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(25,1,9,4,4,'Q4',2.00,0.00,'evaluated','csv',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(26,1,9,5,5,'Q5',2.00,0.00,'evaluated','csv',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(27,1,9,6,8,'Q6',8.00,5.50,'evaluated','rubric',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(28,1,9,7,9,'Q7',8.00,2.00,'evaluated','rubric',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(29,1,10,1,1,'Q1',2.00,NULL,'absent','csv',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(30,1,10,2,2,'Q2',2.00,NULL,'absent','csv',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(31,1,10,3,3,'Q3',2.00,NULL,'absent','csv',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(32,1,10,4,4,'Q4',2.00,NULL,'absent','csv',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(33,1,10,5,5,'Q5',2.00,NULL,'absent','csv',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(34,1,10,6,8,'Q6',8.00,NULL,'absent','csv',4,'2026-12-02 03:59:06','2026-12-02 03:59:06'),(35,1,10,7,9,'Q7',8.00,NULL,'absent','csv',4,'2026-12-02 03:59:06','2026-12-02 03:59:06');
/*!40000 ALTER TABLE `student_question_marks` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `full_name` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `username` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `password_hash` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `role` enum('hod','admin','exam_cell','faculty','student') COLLATE utf8mb4_unicode_ci NOT NULL,
  `department` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Computer Science & Engineering',
  `roll_number` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `employee_id` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `semester` tinyint unsigned DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `last_login_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`),
  UNIQUE KEY `uq_users_username` (`username`),
  UNIQUE KEY `uq_users_roll_number` (`roll_number`),
  UNIQUE KEY `uq_users_employee_id` (`employee_id`),
  KEY `idx_users_role_active` (`role`,`is_active`),
  KEY `idx_users_deleted` (`deleted_at`)
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES (1,'Dr. Rajeshwari Menon','hod.cse@obe360.edu','hod_cs','$2y$10$OF97tX5brREJj9Pmf7JraubfJU8fmHq.jMQ0GTmZwFroAYz6DjXlm','hod','Computer Science & Engineering',NULL,'EMP-HOD-01',NULL,1,'2026-12-02 09:29:22','2026-12-02 03:59:05','2026-12-02 03:59:22',NULL),(2,'Arjun Deshmukh','admin@obe360.edu','admin','$2y$10$nqhZ/Jy3SZQ.ji15A..Sqedhv7iwWOe802075sOWGd5VZE1XUCp9K','admin','Administration',NULL,'EMP-ADM-01',NULL,1,'2026-12-02 09:29:22','2026-12-02 03:59:05','2026-12-02 03:59:22',NULL),(3,'Prof. Arvind Kulkarni','examcell@obe360.edu','exam_cell','$2y$10$jMv8MGkSizaN3kowpz1NOOvQZO4yGOBRBFtNc6atY5YkPe0tEE2ye','exam_cell','Examination Cell',NULL,'EMP-EXM-01',NULL,1,'2026-12-02 09:29:23','2026-12-02 03:59:05','2026-12-02 03:59:23',NULL),(4,'Dr. Priya Sharma','priya.sharma@obe360.edu','fac_sharma','$2y$10$CKhC0MZmlqbyLON4h9DR7OzLLSbySMNYTSAfE3eAOx1ahZEVN31Pe','faculty','Computer Science & Engineering',NULL,'EMP-FAC-01',NULL,1,'2026-12-02 09:29:23','2026-12-02 03:59:05','2026-12-02 03:59:23',NULL),(5,'Prof. Vikram Nair','vikram.nair@obe360.edu','fac_nair','$2y$10$2uUSYgCwscBkpuGxmi3aXeKsspLNGLh/ST8ZUbe3GibxzMQr6748G','faculty','Computer Science & Engineering',NULL,'EMP-FAC-02',NULL,1,NULL,'2026-12-02 03:59:05','2026-12-02 03:59:05',NULL),(6,'Aarav Patel','23cs101@obe360.edu','stu_101','$2y$10$BE59rXtz4rjF.9qN2tVC7OOcue99EjvEUGpMnXc4CuJv4YalfXz66','student','Computer Science & Engineering','23CS101',NULL,4,1,'2026-12-02 09:29:23','2026-12-02 03:59:05','2026-12-02 03:59:23',NULL),(7,'Diya Krishnan','23cs102@obe360.edu','stu_102','$2y$10$N1.fJVNI4A922CfFjJ856uaotuZSQmBy7vkDeY4RojbTuXT/iqQ7u','student','Computer Science & Engineering','23CS102',NULL,4,1,NULL,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(8,'Rohan Verma','23cs103@obe360.edu','stu_103','$2y$10$QCHtDp73VKKNYMP4CsDoGe2CR0nvdPFMuPXJtoTtRvpjQ1RZ9fCx.','student','Computer Science & Engineering','23CS103',NULL,4,1,NULL,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(9,'Sneha Iyer','23cs104@obe360.edu','stu_104','$2y$10$pZYNW8oRyizhwU7mGqLtvuUB.lY0KaP162S5zjOPzt9zP6aDzJqOO','student','Computer Science & Engineering','23CS104',NULL,4,1,NULL,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL),(10,'Kabir Malhotra','23cs105@obe360.edu','stu_105','$2y$10$X.xl7D5G/P/5jb1le.LWt.ZAk30y0nyTyA6V/CP51.dTWhZo8DfRa','student','Computer Science & Engineering','23CS105',NULL,4,1,NULL,'2026-12-02 03:59:06','2026-12-02 03:59:06',NULL);
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-12-02  9:30:59
