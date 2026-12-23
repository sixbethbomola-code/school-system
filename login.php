<?php
session_start();
require 'db.php';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = trim($_POST['username']);
    $password = trim($_POST['password']);
    $role = trim($_POST['role']);

    $stmt = $conn->prepare("SELECT id, full_name, password, role FROM users WHERE username = ? AND role = ?");
    $stmt->bind_param("ss", $username, $role);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 1) {
        $user = $result->fetch_assoc();

        if (password_verify($password, $user['password'])) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['role'] = $user['role'];

            if ($role === 'admin') {
                header("Location: admin_dashboard.php");
            } elseif ($role === 'academic') {
                header("Location: academic_dashboard.php");
            } elseif ($role === 'discipline') {
                header("Location: discipline_dashboard.php");
            } elseif ($role === 'teacher') {
                header("Location: teacher_dashboard.php");
            } elseif ($role === 'bursar') {
                header("Location: bursar_dashboard.php");
            } else {
                header("Location: student_dashboard.php");
            }
            exit();
        } else {
            echo "<script>alert('Invalid Password! Please try again.'); window.location.href='index.html';</script>";
        }
    } else {
        echo "<script>alert('User not found or incorrect Role selected!'); window.location.href='index.html';</script>";
    }
    $stmt->close();
} else {
    header("Location: index.html");
    exit();
}
$conn->close();
?>
