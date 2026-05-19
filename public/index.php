<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $role = $_POST['role'] ?? '';
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    
    if ($role === 'student') {
        $stmt = db()->prepare("SELECT id, name, email, student_number, password FROM students WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        
        if ($user && password_verify($password, $user['password'])) {
            unset($user['password']); // Remove password from session
            $user['role'] = 'student';
            $_SESSION['user'] = $user;
            header('Location: student.php');
            exit;
        } else {
            $error = "البريد الإلكتروني أو كلمة المرور غير صحيحة";
        }
    } elseif ($role === 'admin') {
        $stmt = db()->prepare("SELECT id, name, email, password FROM admins WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        
        if ($user && password_verify($password, $user['password'])) {
            unset($user['password']); // Remove password from session
            $user['role'] = 'admin';
            $_SESSION['user'] = $user;
            header('Location: admin.php');
            exit;
        } else {
            $error = "البريد الإلكتروني أو كلمة المرور غير صحيحة";
        }
    }
}

$user = current_user();
if ($user) {
    if (($user['role'] ?? '') === 'student') {
        header('Location: student.php');
        exit;
    }
    if (($user['role'] ?? '') === 'admin') {
        header('Location: admin.php');
        exit;
    }
}
?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Student Course Registration</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.rtl.min.css" rel="stylesheet">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700&family=Merriweather:wght@700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="bg-campus">
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-5 col-md-7">
            <div class="card shadow-lg border-0 login-card">
                <div class="card-body p-4 p-lg-5">
                    <div class="text-center mb-4">
                        <h1 class="h3 heading-serif">بوابة التسجيل الأكاديمي</h1>
                        <p class="text-muted mb-0">Student Course Registration System</p>
                    </div>

                    <form method="post" class="vstack gap-3">
                        <div>
                            <label class="form-label">الدور</label>
                            <select class="form-select" name="role" required>
                                <option value="student">طالب</option>
                                <option value="admin">مسؤول</option>
                            </select>
                        </div>
                        <div>
                            <label class="form-label">البريد الإلكتروني</label>
                            <input type="email" class="form-control" name="email" required>
                        </div>
                        <div>
                            <label class="form-label">كلمة المرور</label>
                            <input type="password" class="form-control" name="password" required>
                        </div>

                        <button class="btn btn-campus w-100" type="submit">تسجيل الدخول</button>
                    </form>

                    <?php if (isset($error)): ?>
                    <div class="alert alert-danger mt-3" role="alert">
                        <?= htmlspecialchars($error) ?>
                    </div>
                    <?php endif; ?>

                    <hr>
                    
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
