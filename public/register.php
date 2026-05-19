<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$user = current_user();
if (!$user || ($user['role'] ?? '') !== 'student') {
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $courseId = (int)($_POST['course_id'] ?? 0);
    $sectionCode = trim($_POST['section_code'] ?? '');
    
    try {
        $courseStmt = db()->prepare("SELECT id FROM courses WHERE id = ? AND is_active = 1");
        $courseStmt->execute([$courseId]);
        $course = $courseStmt->fetch();
        if (!$course) {
            header('Location: student.php?message=' . urlencode('المساق المحدد غير موجود أو غير نشط') . '&type=danger');
            exit;
        }
        
        $sectionStmt = db()->prepare("SELECT id, capacity FROM course_sections WHERE course_id = ? AND section_code = ? AND is_active = 1");
        $sectionStmt->execute([$courseId, $sectionCode]);
        $section = $sectionStmt->fetch();
        if (!$section) {
            header('Location: student.php?message=' . urlencode('الشعبة المحددة غير موجودة أو غير نشطة') . '&type=danger');
            exit;
        }
        
        // Check if student has completed prerequisites
        $prereqsStmt = db()->prepare("
            SELECT cp.prerequisite_course_id, c.course_code, c.title
            FROM course_prerequisites cp
            JOIN courses c ON cp.prerequisite_course_id = c.id
            WHERE cp.course_id = ?
        ");
        $prereqsStmt->execute([$courseId]);
        $prereqs = $prereqsStmt->fetchAll();
        
        $missingPrereqs = [];
        foreach ($prereqs as $prereq) {
            $checkStmt = db()->prepare("
                SELECT id FROM completed_courses 
                WHERE student_id = ? AND course_id = ? AND completion_status = 'passed'
            ");
            $checkStmt->execute([$user['id'], $prereq['prerequisite_course_id']]);
            if (!$checkStmt->fetch()) {
                $missingPrereqs[] = $prereq['course_code'] . ' - ' . $prereq['title'];
            }
        }
        
        if (!empty($missingPrereqs)) {
            $msg = 'يجب إكمال المتطلبات التالية أولًا: ' . implode(', ', $missingPrereqs);
            header('Location: student.php?message=' . urlencode($msg) . '&type=warning');
            exit;
        }
        
        // Check if student is already registered in any section of this course
        $alreadyRegisteredStmt = db()->prepare("
            SELECT cs.section_code
            FROM registrations r
            JOIN course_sections cs ON r.section_id = cs.id
            WHERE r.student_id = ? AND cs.course_id = ?
        ");
        $alreadyRegisteredStmt->execute([$user['id'], $courseId]);
        $alreadyRegistered = $alreadyRegisteredStmt->fetch();
        if ($alreadyRegistered) {
            $msg = 'أنت مسجل بالفعل في شعبة ' . $alreadyRegistered['section_code'] . ' من هذا المساق';
            header('Location: student.php?message=' . urlencode($msg) . '&type=warning');
            exit;
        }
        
        // Check if section is full
        $registeredCountStmt = db()->prepare("
            SELECT COUNT(*) as count FROM registrations WHERE section_id = ?
        ");
        $registeredCountStmt->execute([$section['id']]);
        $registeredCount = $registeredCountStmt->fetch()['count'];
        
        if ($registeredCount >= $section['capacity']) {
            header('Location: student.php?message=' . urlencode('عذرًا، امتلأت الشعبة المحددة') . '&type=warning');
            exit;
        }
        
        // Register the student
        $regStmt = db()->prepare("INSERT INTO registrations (student_id, section_id) VALUES (?, ?)");
        $regStmt->execute([$user['id'], $section['id']]);
        
        header('Location: student.php?message=' . urlencode('تم التسجيل في المساق بنجاح') . '&type=success');
        exit;
        
    } catch (Exception $e) {
        header('Location: student.php?message=' . urlencode('حدث خطأ أثناء التسجيل: ' . $e->getMessage()) . '&type=danger');
        exit;
    }
} else {
    // If accessed directly without POST, redirect back
    header('Location: student.php');
    exit;
}