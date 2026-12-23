<?php
session_start();
require 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.html");
    exit();
}

$user_id = $_SESSION['user_id'];
$role = $_SESSION['role'];
$message = "";

$dashboard_link = "index.html";
if ($role === 'admin') $dashboard_link = "admin_dashboard.php";
elseif ($role === 'academic') $dashboard_link = "academic_dashboard.php";
elseif ($role === 'discipline') $dashboard_link = "discipline_dashboard.php";
elseif ($role === 'teacher') $dashboard_link = "teacher_dashboard.php";
elseif ($role === 'bursar') $dashboard_link = "bursar_dashboard.php";
elseif ($role === 'student') $dashboard_link = "student_dashboard.php";

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_password'])) {
    $current_pass = $_POST['current_password'];
    $new_pass = $_POST['new_password'];
    $confirm_pass = $_POST['confirm_password'];

    $stmt = $conn->prepare("SELECT password FROM users WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $user_data = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$user_data || !password_verify($current_pass, $user_data['password'])) {
        $message = "<div class='alert error'>Current Password is incorrect!</div>";
    } elseif (strlen($new_pass) < 5) {
        $message = "<div class='alert error'>New Password must be at least 5 characters long!</div>";
    } elseif ($new_pass !== $confirm_pass) {
        $message = "<div class='alert error'>New Password and Confirmation do not match!</div>";
    } else {
        $hashed_new_pass = password_hash($new_pass, PASSWORD_DEFAULT);
        $upd = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
        $upd->bind_param("si", $hashed_new_pass, $user_id);

        if ($upd->execute()) {
            $message = "<div class='alert success'>Success! Your password has been updated. Use your new password on your next login.</div>";
        } else {
            $message = "<div class='alert error'>Error updating password: " . $conn->error . "</div>";
        }
        $upd->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Change Password | Secondary School SMS</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        body { background: linear-gradient(135deg, #1e3c72, #2a5298); min-height: 100vh; display: flex; justify-content: center; align-items: center; padding: 20px; }
        .card-container { background: white; width: 100%; max-width: 430px; padding: 30px; border-radius: 10px; box-shadow: 0 10px 25px rgba(0,0,0,0.2); }
        .header { text-align: center; margin-bottom: 20px; border-bottom: 2px solid #f4f6f9; padding-bottom: 15px; }
        .header h2 { color: #1e3c72; font-size: 22px; margin-bottom: 5px; }
        .header p { color: #666; font-size: 13px; }
        .alert { padding: 12px; border-radius: 5px; margin-bottom: 15px; font-size: 13px; }
        .alert.success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert.error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; margin-bottom: 5px; font-size: 13px; font-weight: 600; color: #333; }
        .form-group input { width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 5px; font-size: 14px; }
        .btn-save { width: 100%; padding: 12px; background: #28a745; color: white; border: none; border-radius: 5px; font-size: 15px; font-weight: bold; cursor: pointer; margin-top: 5px; }
        .btn-save:hover { background: #218838; }
        .back-link { display: block; text-align: center; margin-top: 15px; color: #1e3c72; text-decoration: none; font-size: 14px; font-weight: 600; }
        .back-link:hover { text-decoration: underline; }
    </style>
</head>
<body>

<div class="card-container">
    <div class="header">
        <h2>Change Password</h2>
        <p>User: <strong><?php echo htmlspecialchars($_SESSION['full_name']); ?></strong> (<?php echo ucfirst($role); ?>)</p>
    </div>

    <?php echo $message; ?>

    <form method="POST" action="">
        <div class="form-group">
            <label>Current Password</label>
            <input type="password" name="current_password" placeholder="Enter your current password" required>
        </div>

        <div class="form-group">
            <label>New Password</label>
            <input type="password" name="new_password" placeholder="Minimum 5 characters" required>
        </div>

        <div class="form-group">
            <label>Confirm New Password</label>
            <input type="password" name="confirm_password" placeholder="Re-enter new password" required>
        </div>

        <button type="submit" name="update_password" class="btn-save">Update Password</button>
    </form>

    <a href="<?php echo $dashboard_link; ?>" class="back-link">&larr; Back to Dashboard</a>
</div>

</body>
</html>
