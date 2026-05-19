<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$user = current_user();
if (!$user || ($user['role'] ?? '') !== 'student') {
    header('Location: index.php');
    exit;
}

// Process dropping a course
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $courseId = (int)($_POST['course_id'] ?? 0);
    
    try {
        // Find the registration to drop
        $regStmt = db()->prepare("
            SELECT r.id, cs.section_code, c.course_code, c.title
            FROM registrations r
            JOIN course_sections cs ON r.section_id = cs.id
            JOIN courses c ON cs.course_id = c.id
            WHERE r.student_id = ? AND c.id = ?
        ");
        $regStmt->execute([$user['id'], $courseId]);
        $registration = $regStmt->fetch();
        
        if (!$registration) {
            header('Location: student.php?message=' . urlencode('لا يوجد لديك تسجيل في هذا المساق') . '&type=warning');
            exit;
        }
        
        // Delete the registration
        $delStmt = db()->prepare("DELETE FROM registrations WHERE id = ?");
        $delStmt->execute([$registration['id']]);
        
        $msg = 'تم إلغاء التسجيل من مساق ' . $registration['course_code'] . ' شعبة ' . $registration['section_code'] . ' بنجاح';
        header('Location: student.php?message=' . urlencode($msg) . '&type=info');
        exit;
        
    } catch (Exception $e) {
        header('Location: student.php?message=' . urlencode('حدث خطأ أثناء إلغاء التسجيل: ' . $e->getMessage()) . '&type=danger');
        exit;
    }
} else {
    // If accessed directly without POST, redirect back
    header('Location: student.php');
    exit;
}