<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
$user = current_user();
if (!$user || ($user['role'] ?? '') !== 'admin') {
    header('Location: index.php');
    exit;
}

$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (isset($_POST['action'])) {
            switch ($_POST['action']) {
                case 'add_course':
                    $stmt = db()->prepare("INSERT INTO courses (course_code, title, description, credit_hours) VALUES (?, ?, ?, ?)");
                    $stmt->execute([
                        $_POST['course_code'],
                        $_POST['title'],
                        $_POST['description'] ?? '',
                        (int)$_POST['credit_hours'] ?: 3
                    ]);
                    $message = 'تم إضافة المساق بنجاح';
                    $messageType = 'success';
                    break;
                    
                case 'update_course':
                    $stmt = db()->prepare("UPDATE courses SET course_code=?, title=?, description=?, credit_hours=? WHERE id=?");
                    $stmt->execute([
                        $_POST['course_code'],
                        $_POST['title'],
                        $_POST['description'] ?? '',
                        (int)$_POST['credit_hours'] ?: 3,
                        $_POST['id']
                    ]);
                    $message = 'تم تعديل المساق بنجاح';
                    $messageType = 'success';
                    break;
                    
                case 'delete_course':
                    $stmt = db()->prepare("UPDATE courses SET is_active=0 WHERE id=?");
                    $stmt->execute([$_POST['id']]);
                    $message = 'تم حذف المساق بنجاح';
                    $messageType = 'success';
                    break;
                    
                case 'add_section':
                    // Check if section code already exists for this course
                    $checkStmt = db()->prepare("SELECT id FROM course_sections WHERE course_id=? AND section_code=?");
                    $checkStmt->execute([$_POST['course_id'], $_POST['section_code']]);
                    if ($checkStmt->fetch()) {
                        throw new Exception('الشعبة موجودة مسبقًا لهذا المساق');
                    }
                    
                    $stmt = db()->prepare("INSERT INTO course_sections (course_id, classroom_id, section_code, capacity) VALUES (?, ?, ?, ?)");
                    $stmt->execute([
                        $_POST['course_id'],
                        $_POST['classroom_id'],
                        $_POST['section_code'],
                        (int)$_POST['capacity'] ?: 30
                    ]);
                    $sectionId = (int)db()->lastInsertId();
                    
                    // Add schedule if provided
                    if (!empty($_POST['day']) && !empty($_POST['start_time']) && !empty($_POST['end_time'])) {
                        $scheduleStmt = db()->prepare("INSERT INTO section_schedule (section_id, day_of_week, start_time, end_time) VALUES (?, ?, ?, ?)");
                        $scheduleStmt->execute([
                            $sectionId,
                            $_POST['day'],
                            $_POST['start_time'],
                            $_POST['end_time']
                        ]);
                    }
                    
                    $message = 'تم إضافة الشعبة والجدول الزمني بنجاح';
                    $messageType = 'success';
                    break;
                    
                case 'add_prerequisite':
                    $stmt = db()->prepare("INSERT IGNORE INTO course_prerequisites (course_id, prerequisite_course_id) VALUES (?, ?)");
                    $stmt->execute([$_POST['course_id'], $_POST['prerequisite_course_id']]);
                    $message = 'تم إضافة المتطلب السابق بنجاح';
                    $messageType = 'success';
                    break;
                    
                case 'remove_prerequisite':
                    $stmt = db()->prepare("DELETE FROM course_prerequisites WHERE id=?");
                    $stmt->execute([$_POST['id']]);
                    $message = 'تم إزالة المتطلب السابق بنجاح';
                    $messageType = 'success';
                    break;
                    
                case 'save_completion':
                    // Check if completion record already exists
                    $checkStmt = db()->prepare("SELECT id FROM completed_courses WHERE student_id=? AND course_id=?");
                    $checkStmt->execute([$_POST['student_id'], $_POST['course_id']]);
                    $existing = $checkStmt->fetch();
                    
                    if ($existing) {
                        // Update existing record
                        $stmt = db()->prepare("UPDATE completed_courses SET completion_status=? WHERE id=?");
                        $stmt->execute([$_POST['status'], $existing['id']]);
                    } else {
                        // Insert new record
                        $stmt = db()->prepare("INSERT INTO completed_courses (student_id, course_id, completion_status) VALUES (?, ?, ?)");
                        $stmt->execute([$_POST['student_id'], $_POST['course_id'], $_POST['status']]);
                    }
                    
                    // Remove any active registration for this student in this course
                    $deleteRegStmt = db()->prepare(
                        "DELETE r
                         FROM registrations r
                         JOIN course_sections s ON s.id = r.section_id
                         WHERE r.student_id = ?
                           AND s.course_id = ?"
                    );
                    $deleteRegStmt->execute([$_POST['student_id'], $_POST['course_id']]);
                    
                    $message = 'تم حفظ نتيجة الطالب وتحديث التسجيلات';
                    $messageType = 'success';
                    break;
            }
        }
    } catch (Exception $e) {
        $message = $e->getMessage();
        $messageType = 'danger';
    }
}

// Fetch data for tabs
$overviewStmt = db()->query("
    SELECT 
        (SELECT COUNT(*) FROM students) AS total_students,
        (SELECT COUNT(*) FROM courses WHERE is_active=1) AS active_courses,
        (SELECT COUNT(*) FROM course_sections WHERE is_active=1) AS active_sections,
        (SELECT COUNT(*) FROM registrations) AS total_registrations
");

$coursesStmt = db()->query("
    SELECT c.*, 
           (SELECT COUNT(*) FROM course_sections WHERE course_id=c.id AND is_active=1) AS sections_count
    FROM courses c 
    WHERE c.is_active=1 
    ORDER BY c.course_code
");

$classroomsStmt = db()->query("SELECT id, CONCAT(building_name, ' - ', room_name) as name FROM classrooms ORDER BY building_name, room_name");

$sectionsStmt = db()->query("
    SELECT cs.id, cs.section_code, cs.capacity, 
           c.course_code, c.title,
           cl.building_name, cl.room_name,
           (SELECT COUNT(*) FROM registrations WHERE section_id=cs.id) AS registered_count
    FROM course_sections cs
    JOIN courses c ON cs.course_id = c.id
    JOIN classrooms cl ON cs.classroom_id = cl.id
    WHERE cs.is_active=1
    ORDER BY c.course_code, cs.section_code
");

$allCoursesStmt = db()->query("SELECT id, course_code, title FROM courses WHERE is_active=1 ORDER BY course_code");

$prerequisitesStmt = db()->query("
    SELECT cp.id, c1.course_code as course_code, c1.title as course_title,
           c2.course_code as prereq_code, c2.title as prereq_title
    FROM course_prerequisites cp
    JOIN courses c1 ON cp.course_id = c1.id
    JOIN courses c2 ON cp.prerequisite_course_id = c2.id
    ORDER BY c1.course_code
");

$studentsStmt = db()->query("SELECT id, name, student_number FROM students ORDER BY name");

$completionsStmt = db()->query("
    SELECT cc.id, s.name as student_name, s.student_number, c.course_code, c.title, cc.completion_status
    FROM completed_courses cc
    JOIN students s ON cc.student_id = s.id
    JOIN courses c ON cc.course_id = c.id
    ORDER BY s.name, c.course_code
");

?>

<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>لوحة الإدارة</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.rtl.min.css" rel="stylesheet">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700&family=Merriweather:wght@700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="dashboard-bg">
<nav class="navbar navbar-expand-lg campus-navbar sticky-top">
    <div class="container">
        <span class="navbar-brand heading-serif">لوحة إدارة التسجيل</span>
        <div class="ms-auto d-flex align-items-center gap-3">
            <span class="text-white small"><?= htmlspecialchars($user['name']) ?></span>
            <a href="logout.php" class="btn btn-sm btn-light">تسجيل الخروج</a>
        </div>
    </div>
</nav>

<div class="container py-4">
    <?php if ($message): ?>
    <div class="alert alert-<?= $messageType ?> alert-dismissible fade show" role="alert">
        <?= htmlspecialchars($message) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
    <?php endif; ?>

    <ul class="nav nav-tabs" id="adminTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#overview" type="button">نظرة عامة</button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#courses" type="button">إدارة المساقات</button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#sections" type="button">الشعب والقاعات</button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#prereqs" type="button">المتطلبات السابقة</button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#completions" type="button">نتائج الطلاب</button>
        </li>
    </ul>

    <div class="tab-content border border-top-0 bg-white p-3 shadow-sm">
        <div class="tab-pane fade show active" id="overview">
            <div class="row g-3 mb-4">
                <div class="col-md-3">
                    <div class="card text-center bg-primary text-white">
                        <div class="card-body">
                            <h3><?php $overview = $overviewStmt->fetch(); echo $overview['total_students']; ?></h3>
                            <p class="mb-0">إجمالي الطلاب</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card text-center bg-success text-white">
                        <div class="card-body">
                            <h3><?= $overview['active_courses'] ?></h3>
                            <p class="mb-0">المساقات النشطة</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card text-center bg-info text-white">
                        <div class="card-body">
                            <h3><?= $overview['active_sections'] ?></h3>
                            <p class="mb-0">إجمالي الشعب</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card text-center bg-warning text-dark">
                        <div class="card-body">
                            <h3><?= $overview['total_registrations'] ?></h3>
                            <p class="mb-0">إجمالي التسجيلات</p>
                        </div>
                    </div>
                </div>
            </div>
            
            <h4 class="mb-3">أحدث التسجيلات</h4>
            <div class="table-responsive">
                <table class="table table-striped">
                    <thead>
                        <tr>
                            <th>اسم الطالب</th>
                            <th>رقم الطالب</th>
                            <th>رمز المساق</th>
                            <th>عنوان المساق</th>
                            <th>شعبة</th>
                            <th>تاريخ التسجيل</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $recentRegs = db()->query("
                            SELECT r.registration_date, s.name as student_name, s.student_number, 
                                   c.course_code, c.title, cs.section_code
                            FROM registrations r
                            JOIN students s ON r.student_id = s.id
                            JOIN course_sections cs ON r.section_id = cs.id
                            JOIN courses c ON cs.course_id = c.id
                            ORDER BY r.registration_date DESC
                            LIMIT 10
                        ");
                        while ($reg = $recentRegs->fetch()):
                        ?>
                        <tr>
                            <td><?= htmlspecialchars($reg['student_name']) ?></td>
                            <td><?= htmlspecialchars($reg['student_number']) ?></td>
                            <td><?= htmlspecialchars($reg['course_code']) ?></td>
                            <td><?= htmlspecialchars($reg['title']) ?></td>
                            <td><?= htmlspecialchars($reg['section_code']) ?></td>
                            <td><?= $reg['registration_date'] ?></td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="tab-pane fade" id="courses">
            <form method="post" class="row g-3 mb-3">
                <input type="hidden" name="action" value="add_course">
                <div class="col-md-2"><input name="course_code" class="form-control" placeholder="Code" required></div>
                <div class="col-md-3"><input name="title" class="form-control" placeholder="Title" required></div>
                <div class="col-md-3"><input name="description" class="form-control" placeholder="Description"></div>
                <div class="col-md-2"><input name="credit_hours" class="form-control" type="number" min="1" value="3" required></div>
                <div class="col-md-2 d-grid"><button type="submit" class="btn btn-campus">إضافة مساق</button></div>
            </form>
            <div class="table-responsive">
                <table class="table table-striped">
                    <thead>
                        <tr>
                            <th>رمز المساق</th>
                            <th>العنوان</th>
                            <th>الوصف</th>
                            <th>ساعات معتمدة</th>
                            <th>الشعب</th>
                            <th>إجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($course = $coursesStmt->fetch()): ?>
                        <tr>
                            <td><?= htmlspecialchars($course['course_code']) ?></td>
                            <td><?= htmlspecialchars($course['title']) ?></td>
                            <td><?= htmlspecialchars(substr($course['description'], 0, 50)) ?><?= strlen($course['description']) > 50 ? '...' : '' ?></td>
                            <td><?= $course['credit_hours'] ?></td>
                            <td><?= $course['sections_count'] ?></td>
                            <td>
                                <form method="post" class="d-inline" onsubmit="return confirm('هل أنت متأكد؟')">
                                    <input type="hidden" name="action" value="delete_course">
                                    <input type="hidden" name="id" value="<?= $course['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">حذف</button>
                                </form>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="tab-pane fade" id="sections">
            <form method="post" class="card border-0 bg-light mb-3">
                <input type="hidden" name="action" value="add_section">
                <div class="card-body">
                    <div class="row g-2">
                        <div class="col-md-3">
                            <label class="form-label small mb-1">المساق</label>
                            <select name="course_id" class="form-select" required>
                                <option value="">اختر مساقًا</option>
                                <?php 
                                $allCoursesForSec = db()->query("SELECT id, course_code, title FROM courses WHERE is_active=1 ORDER BY course_code");
                                while ($course = $allCoursesForSec->fetch()): 
                                ?>
                                <option value="<?= $course['id'] ?>"><?= htmlspecialchars($course['course_code']) ?> - <?= htmlspecialchars($course['title']) ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small mb-1">رمز الشعبة</label>
                            <input name="section_code" class="form-control" placeholder="A, B, etc." required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small mb-1">القاعة</label>
                            <select name="classroom_id" class="form-select" required>
                                <option value="">اختر قاعة</option>
                                <?php while ($classroom = $classroomsStmt->fetch()): ?>
                                <option value="<?= $classroom['id'] ?>"><?= htmlspecialchars($classroom['name']) ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small mb-1">السعة</label>
                            <input name="capacity" type="number" min="1" class="form-control" placeholder="Capacity" value="30">
                        </div>
                        <div class="col-md-2 d-grid">
                            <label class="form-label small mb-1">&nbsp;</label>
                            <button type="submit" class="btn btn-campus">إضافة شعبة</button>
                        </div>
                    </div>
                    <div class="row g-2 mt-2">
                        <div class="col-md-4">
                            <label class="form-label small mb-1">اليوم</label>
                            <select name="day" class="form-select">
                                <option value="">اختر يومًا</option>
                                <option value="Sunday">الأحد</option>
                                <option value="Monday">الاثنين</option>
                                <option value="Tuesday">الثلاثاء</option>
                                <option value="Wednesday">الأربعاء</option>
                                <option value="Thursday">الخميس</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small mb-1">وقت البدء</label>
                            <input name="start_time" type="time" class="form-control" value="09:00">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small mb-1">وقت الانتهاء</label>
                            <input name="end_time" type="time" class="form-control" value="10:30">
                        </div>
                    </div>
                </div>
            </form>
            
            <div class="table-responsive">
                <table class="table table-striped">
                    <thead>
                        <tr>
                            <th>رمز المساق</th>
                            <th>المساق</th>
                            <th>الشعبة</th>
                            <th>القاعة</th>
                            <th>السعة</th>
                            <th>المسجلين</th>
                            <th>المنسبة</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $sectionsStmt = db()->query("
                            SELECT cs.id, cs.section_code, cs.capacity, 
                                   c.course_code, c.title,
                                   cl.building_name, cl.room_name,
                                   (SELECT COUNT(*) FROM registrations WHERE section_id=cs.id) AS registered_count
                            FROM course_sections cs
                            JOIN courses c ON cs.course_id = c.id
                            JOIN classrooms cl ON cs.classroom_id = cl.id
                            WHERE cs.is_active=1
                            ORDER BY c.course_code, cs.section_code
                        ");
                        while ($section = $sectionsStmt->fetch()): 
                            $occupancyRate = $section['capacity'] > 0 ? round(($section['registered_count'] / $section['capacity']) * 100, 1) : 0;
                        ?>
                        <tr>
                            <td><?= htmlspecialchars($section['course_code']) ?></td>
                            <td><?= htmlspecialchars($section['title']) ?></td>
                            <td><?= htmlspecialchars($section['section_code']) ?></td>
                            <td><?= htmlspecialchars($section['building_name']) ?> - <?= htmlspecialchars($section['room_name']) ?></td>
                            <td><?= $section['capacity'] ?></td>
                            <td><?= $section['registered_count'] ?></td>
                            <td>
                                <div class="progress" style="height: 20px;">
                                    <div class="progress-bar <?= $occupancyRate > 90 ? 'bg-danger' : ($occupancyRate > 70 ? 'bg-warning' : 'bg-success') ?>" 
                                         role="progressbar" 
                                         style="width: <?= $occupancyRate ?>%">
                                        <?= $occupancyRate ?>%
                                    </div>
                                </div>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="tab-pane fade" id="prereqs">
            <form method="post" class="row g-2 mb-3">
                <input type="hidden" name="action" value="add_prerequisite">
                <div class="col-md-5">
                    <label class="form-label small mb-1">المساق</label>
                    <select name="course_id" class="form-select" required>
                        <option value="">اختر مساقًا</option>
                        <?php 
                        $allCoursesForPrereq = db()->query("SELECT id, course_code, title FROM courses WHERE is_active=1 ORDER BY course_code");
                        while ($course = $allCoursesForPrereq->fetch()): 
                        ?>
                        <option value="<?= $course['id'] ?>"><?= htmlspecialchars($course['course_code']) ?> - <?= htmlspecialchars($course['title']) ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="col-md-5">
                    <label class="form-label small mb-1">المتطلب السابق</label>
                    <select name="prerequisite_course_id" class="form-select" required>
                        <option value="">اختر مساقًا</option>
                        <?php 
                        $allCoursesForPrereq2 = db()->query("SELECT id, course_code, title FROM courses WHERE is_active=1 ORDER BY course_code");
                        while ($course = $allCoursesForPrereq2->fetch()): 
                        ?>
                        <option value="<?= $course['id'] ?>"><?= htmlspecialchars($course['course_code']) ?> - <?= htmlspecialchars($course['title']) ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="col-md-2 d-grid">
                    <label class="form-label small mb-1">&nbsp;</label>
                    <button type="submit" class="btn btn-campus">إضافة</button>
                </div>
            </form>
            
            <div class="table-responsive">
                <table class="table table-striped">
                    <thead>
                        <tr>
                            <th>المساق</th>
                            <th>المتطلب السابق</th>
                            <th>إجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($prereq = $prerequisitesStmt->fetch()): ?>
                        <tr>
                            <td><?= htmlspecialchars($prereq['course_code']) ?> - <?= htmlspecialchars($prereq['course_title']) ?></td>
                            <td><?= htmlspecialchars($prereq['prereq_code']) ?> - <?= htmlspecialchars($prereq['prereq_title']) ?></td>
                            <td>
                                <form method="post" class="d-inline" onsubmit="return confirm('هل أنت متأكد؟')">
                                    <input type="hidden" name="action" value="remove_prerequisite">
                                    <input type="hidden" name="id" value="<?= $prereq['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">إزالة</button>
                                </form>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="tab-pane fade" id="completions">
            <form method="post" class="card border-0 bg-light mb-3">
                <input type="hidden" name="action" value="save_completion">
                <div class="card-body">
                    <div class="row g-2">
                        <div class="col-md-4">
                            <label class="form-label small mb-1">الطالب</label>
                            <select name="student_id" class="form-select" required>
                                <option value="">اختر طالبًا</option>
                                <?php while ($student = $studentsStmt->fetch()): ?>
                                <option value="<?= $student['id'] ?>"><?= htmlspecialchars($student['name']) ?> - <?= htmlspecialchars($student['student_number']) ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small mb-1">المساق</label>
                            <select name="course_id" class="form-select" required>
                                <option value="">اختر مساقًا</option>
                                <?php 
                                $allCoursesForComp = db()->query("SELECT id, course_code, title FROM courses WHERE is_active=1 ORDER BY course_code");
                                while ($course = $allCoursesForComp->fetch()): 
                                ?>
                                <option value="<?= $course['id'] ?>"><?= htmlspecialchars($course['course_code']) ?> - <?= htmlspecialchars($course['title']) ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small mb-1">الحالة</label>
                            <select name="status" class="form-select" required>
                                <option value="passed">ناجح</option>
                                <option value="failed">راسب</option>
                                <option value="incomplete">غير مكتمل</option>
                            </select>
                        </div>
                        <div class="col-md-2 d-grid">
                            <label class="form-label small mb-1">&nbsp;</label>
                            <button type="submit" class="btn btn-campus">حفظ النتيجة</button>
                        </div>
                    </div>
                </div>
            </form>
            
            <div class="table-responsive">
                <table class="table table-striped">
                    <thead>
                        <tr>
                            <th>الطالب</th>
                            <th>المساق</th>
                            <th>الحالة</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($completion = $completionsStmt->fetch()): ?>
                        <tr>
                            <td><?= htmlspecialchars($completion['student_name']) ?> (<?= htmlspecialchars($completion['student_number']) ?>)</td>
                            <td><?= htmlspecialchars($completion['course_code']) ?> - <?= htmlspecialchars($completion['title']) ?></td>
                            <td>
                                <span class="badge <?= $completion['completion_status'] === 'passed' ? 'bg-success' : ($completion['completion_status'] === 'failed' ? 'bg-danger' : 'bg-warning') ?>">
                                    <?= $completion['completion_status'] === 'passed' ? 'ناجح' : ($completion['completion_status'] === 'failed' ? 'راسب' : 'غير مكتمل') ?>
                                </span>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>