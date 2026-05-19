<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = current_user();
if (!$user || ($user['role'] ?? '') !== 'student') {
    header('Location: index.php');
    exit;
}

$completedStmt = db()->prepare("
    SELECT c.id
    FROM completed_courses cc
    JOIN courses c ON cc.course_id = c.id
    WHERE cc.student_id = ? AND cc.completion_status = 'passed'
");
$completedStmt->execute([$user['id']]);
$completedCourses = $completedStmt->fetchAll();
$completedIds = array_column($completedCourses, 'id');

$registeredStmt = db()->prepare("
    SELECT DISTINCT c.id
    FROM registrations r
    JOIN course_sections cs ON r.section_id = cs.id
    JOIN courses c ON cs.course_id = c.id
    WHERE r.student_id = ?
");
$registeredStmt->execute([$user['id']]);
$registeredCourses = $registeredStmt->fetchAll();
$registeredIds = array_column($registeredCourses, 'id');

$excludeCourseIds = array_merge($completedIds, $registeredIds);

$excludeList = implode(',', array_fill(0, count($excludeCourseIds), '?'));
$excludeParams = $excludeCourseIds;

$sql = "
    SELECT c.*, 
           GROUP_CONCAT(
               CONCAT(cs.section_code, '|', cs.capacity, '|', COALESCE(r.count, 0))
               SEPARATOR ';'
           ) as sections_data
    FROM courses c
    LEFT JOIN course_sections cs ON c.id = cs.course_id AND cs.is_active = 1
    LEFT JOIN classrooms cl ON cs.classroom_id = cl.id
    LEFT JOIN (
        SELECT section_id, COUNT(*) as count 
        FROM registrations 
        GROUP BY section_id
    ) r ON cs.id = r.section_id
    WHERE c.is_active = 1";

if (!empty($excludeCourseIds)) {
    $sql .= " AND c.id NOT IN (" . $excludeList . ")";
}

$sql .= "
    GROUP BY c.id
    ORDER BY c.course_code";

$stmt = db()->prepare($sql);

// Execute with the parameters if we have courses to exclude
if (!empty($excludeCourseIds)) {
    $stmt->execute($excludeParams);
} else {
    $stmt->execute([]);
}

$regsStmt = db()->prepare("
    SELECT c.*, cs.section_code, s.day_of_week, s.start_time, s.end_time, cl.building_name, cl.room_name
    FROM registrations r
    JOIN course_sections cs ON r.section_id = cs.id
    JOIN courses c ON cs.course_id = c.id
    LEFT JOIN section_schedule s ON cs.id = s.section_id
    LEFT JOIN classrooms cl ON cs.classroom_id = cl.id
    WHERE r.student_id = ?
");
$regsStmt->execute([$user['id']]);
$registrations = $regsStmt->fetchAll();

// Fetch completed courses
$completedStmt2 = db()->prepare("
    SELECT c.*, cc.completion_status
    FROM completed_courses cc
    JOIN courses c ON cc.course_id = c.id
    WHERE cc.student_id = ?
");
$completedStmt2->execute([$user['id']]);
$completedCourses = $completedStmt2->fetchAll();

?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>لوحة الطالب</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.rtl.min.css" rel="stylesheet">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700&family=Merriweather:wght@700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="dashboard-bg">
<nav class="navbar navbar-expand-lg campus-navbar sticky-top">
    <div class="container">
        <span class="navbar-brand heading-serif">البوابة الأكاديمية</span>
        <div class="ms-auto d-flex align-items-center gap-3">
            <span class="text-white small"><?= htmlspecialchars($user['name']) ?> - <?= htmlspecialchars($user['student_number']) ?></span>
            <a href="logout.php" class="btn btn-sm btn-light">تسجيل الخروج</a>
        </div>
    </div>
</nav>

<div class="container py-4">
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <div class="row g-3 align-items-end">
                <div class="col-md-6">
                    <label class="form-label">بحث عن مساق</label>
                    <input id="searchInput" type="text" class="form-control" placeholder="CS101 أو عنوان المساق">
                </div>
                <div class="col-md-3">
                    <button id="searchBtn" class="btn btn-campus w-100">بحث</button>
                </div>
                <div class="col-md-3">
                    <button id="refreshBtn" class="btn btn-outline-secondary w-100">تحديث</button>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white border-0 py-3">
                    <h2 class="h5 mb-0">المساقات المتاحة والشعب</h2>
                </div>
                <div class="card-body" id="coursesContainer">
                    <?php while ($course = $stmt->fetch()): ?>
                    <?php 
                        $sections = [];
                        if ($course['sections_data']) {
                            $sectionsData = explode(';', $course['sections_data']);
                            foreach ($sectionsData as $sectionStr) {
                                $parts = explode('|', $sectionStr);
                                if (count($parts) === 3) {
                                    $sections[] = [
                                        'code' => $parts[0],
                                        'capacity' => $parts[1],
                                        'registered' => $parts[2]
                                    ];
                                }
                            }
                        }
                    ?>
                    <div class="mb-4 border-bottom pb-3">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <h5 class="mb-1"><?= htmlspecialchars($course['course_code']) ?> - <?= htmlspecialchars($course['title']) ?></h5>
                                <p class="text-muted small mb-2"><?= htmlspecialchars($course['description']) ?></p>
                                <small class="text-muted">ساعات المعتمدة: <?= $course['credit_hours'] ?></small>
                            </div>
                        </div>
                        
                        <?php if (!empty($sections)): ?>
                        <div class="mt-2">
                            <?php foreach ($sections as $section): ?>
                                <?php $availableSpots = $section['capacity'] - $section['registered']; ?>
                                <form method="post" action="register.php" class="d-inline-block me-2 mb-2">
                                    <input type="hidden" name="course_id" value="<?= $course['id'] ?>">
                                    <input type="hidden" name="section_code" value="<?= $section['code'] ?>">
                                    <button type="submit" class="btn btn-sm <?= $availableSpots > 0 ? 'btn-outline-primary' : 'btn-outline-secondary disabled' ?>" 
                                            <?= $availableSpots <= 0 ? 'disabled' : '' ?>>
                                        شعبة <?= $section['code'] ?> (<?= $availableSpots ?>/<?= $section['capacity'] ?>)
                                    </button>
                                </form>
                            <?php endforeach; ?>
                        </div>
                        <?php else: ?>
                        <div class="mt-2">
                            <span class="badge bg-warning">لا توجد شعب نشطة لهذا المساق</span>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endwhile; ?>
                    
                    <?php if ($stmt->rowCount() === 0): ?>
                        <p class="text-muted text-center">لا توجد مساقات متاحة للتسجيل. ربما قمت بالتسجيل في جميع المساقات أو أنهيتها.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white border-0 py-3">
                    <h2 class="h5 mb-0">مساقاتي المسجلة</h2>
                </div>
                <div class="card-body" id="myRegsContainer">
                    <?php if (!empty($registrations)): ?>
                        <?php
                        $groupedRegistrations = [];
                        foreach ($registrations as $reg) {
                            $key = $reg['id'];
                            if (!isset($groupedRegistrations[$key])) {
                                $groupedRegistrations[$key] = $reg;
                                $groupedRegistrations[$key]['schedules'] = [];
                            }
                            if ($reg['day_of_week']) {
                                $groupedRegistrations[$key]['schedules'][] = [
                                    'day' => $reg['day_of_week'],
                                    'start_time' => $reg['start_time'],
                                    'end_time' => $reg['end_time'],
                                    'building' => $reg['building_name'],
                                    'room' => $reg['room_name']
                                ];
                            }
                        }
                        ?>
                        <?php foreach ($groupedRegistrations as $reg): ?>
                        <div class="border-bottom pb-3 mb-3">
                            <h6><?= htmlspecialchars($reg['course_code']) ?> - <?= htmlspecialchars($reg['title']) ?></h6>
                            <p class="small text-muted mb-1">شعبة <?= htmlspecialchars($reg['section_code']) ?></p>
                            
                            <?php if (!empty($reg['schedules'])): ?>
                                <?php foreach ($reg['schedules'] as $schedule): ?>
                                <p class="small mb-1">
                                    <i class="fas fa-clock me-1"></i>
                                    <?= $schedule['day'] ?> 
                                    <?= substr($schedule['start_time'], 0, 5) ?> - <?= substr($schedule['end_time'], 0, 5) ?>
                                    <br>
                                    <i class="fas fa-map-marker-alt me-1"></i>
                                    <?= htmlspecialchars($schedule['building']) ?> - <?= htmlspecialchars($schedule['room']) ?>
                                </p>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            
                            <form method="post" action="drop.php" class="d-inline-block ms-2">
                                <input type="hidden" name="course_id" value="<?= $reg['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger">إلغاء التسجيل</button>
                            </form>
                        </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p class="text-muted">لم تسجل في أي مساقات بعد</p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white border-0 py-3">
                    <h2 class="h5 mb-0">المساقات المكتملة</h2>
                </div>
                <div class="card-body" id="completedCoursesContainer">
                    <?php if (!empty($completedCourses)): ?>
                        <?php foreach ($completedCourses as $course): ?>
                        <div class="border-bottom pb-2 mb-2">
                            <h6><?= htmlspecialchars($course['course_code']) ?> - <?= htmlspecialchars($course['title']) ?></h6>
                            <span class="badge <?= $course['completion_status'] === 'passed' ? 'bg-success' : ($course['completion_status'] === 'failed' ? 'bg-danger' : 'bg-warning') ?>">
                                <?= $course['completion_status'] === 'passed' ? 'ناجح' : ($course['completion_status'] === 'failed' ? 'راسب' : 'غير مكتمل') ?>
                            </span>
                        </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p class="text-muted">لا توجد مساقات مكتملة</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Alert Modal -->
<div class="modal fade" id="alertModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">الرسالة</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="alertMessage">
                <!-- Message will be inserted here by JS -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إغلاق</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Simple search functionality
    document.getElementById('searchBtn').addEventListener('click', function() {
        const searchTerm = document.getElementById('searchInput').value.toLowerCase();
        const courses = document.querySelectorAll('#coursesContainer > div');
        
        courses.forEach(course => {
            const text = course.textContent.toLowerCase();
            if (text.includes(searchTerm)) {
                course.style.display = '';
            } else {
                course.style.display = 'none';
            }
        });
    });

    document.getElementById('refreshBtn').addEventListener('click', function() {
        window.location.reload();
    });
    
    // Show alert modal if there's a message in URL
    const urlParams = new URLSearchParams(window.location.search);
    const message = urlParams.get('message');
    const messageType = urlParams.get('type') || 'info';
    
    if (message) {
        document.getElementById('alertMessage').innerHTML = decodeURIComponent(message);
        const modal = new bootstrap.Modal(document.getElementById('alertModal'));
        modal.show();
    }
</script>
</body>
</html>