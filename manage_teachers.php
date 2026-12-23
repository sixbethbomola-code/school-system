<?php
session_start();
require 'db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: index.html");
    exit();
}

$message = "";

// 1. REGISTER NEW TEACHER
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['add_teacher'])) {
    $staff_id = trim($_POST['staff_id']);
    $full_name = trim($_POST['full_name']);
    $gender = $_POST['gender'];
    $subject_taught = trim($_POST['subject_taught']);
    $phone = trim($_POST['phone']);

    $check = $conn->prepare("SELECT id FROM teachers WHERE staff_id = ?");
    $check->bind_param("s", $staff_id);
    $check->execute();
    $check->store_result();

    if ($check->num_rows > 0) {
        $message = "<div class='alert error'>Staff ID ($staff_id) is already registered!</div>";
    } else {
        $stmt = $conn->prepare("INSERT INTO teachers (staff_id, full_name, gender, subject_taught, phone) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("sssss", $staff_id, $full_name, $gender, $subject_taught, $phone);
        
        if ($stmt->execute()) {
            $default_pass = password_hash("12345", PASSWORD_DEFAULT);
            $role = "teacher";
            $user_stmt = $conn->prepare("INSERT IGNORE INTO users (full_name, username, password, role) VALUES (?, ?, ?, ?)");
            $user_stmt->bind_param("ssss", $full_name, $staff_id, $default_pass, $role);
            $user_stmt->execute();
            $user_stmt->close();

            $message = "<div class='alert success'>Teacher <strong>$full_name</strong> registered! Login Username: <strong>$staff_id</strong>, Default Password: <strong>12345</strong></div>";
        } else {
            $message = "<div class='alert error'>Error: " . $conn->error . "</div>";
        }
        $stmt->close();
    }
    $check->close();
}

// 2. UPDATE TEACHER (EDIT)
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_teacher'])) {
    $id = intval($_POST['teacher_id']);
    $staff_id = trim($_POST['staff_id']);
    $full_name = trim($_POST['full_name']);
    $gender = $_POST['gender'];
    $subject_taught = trim($_POST['subject_taught']);
    $phone = trim($_POST['phone']);

    $upd = $conn->prepare("UPDATE teachers SET full_name = ?, gender = ?, subject_taught = ?, phone = ? WHERE id = ?");
    $upd->bind_param("ssssi", $full_name, $gender, $subject_taught, $phone, $id);
    if ($upd->execute()) {
        $u_upd = $conn->prepare("UPDATE users SET full_name = ? WHERE username = ?");
        $u_upd->bind_param("ss", $full_name, $staff_id);
        $u_upd->execute();
        $u_upd->close();

        $message = "<div class='alert success'>Teacher details for <strong>$full_name</strong> updated successfully!</div>";
    }
    $upd->close();
}

// 3. DELETE TEACHER
if (isset($_GET['delete_id'])) {
    $delete_id = intval($_GET['delete_id']);
    $del_stmt = $conn->prepare("DELETE FROM teachers WHERE id = ?");
    $del_stmt->bind_param("i", $delete_id);
    if ($del_stmt->execute()) {
        $message = "<div class='alert success'>Teacher record deleted successfully!</div>";
    }
    $del_stmt->close();
}

$edit_teacher = null;
if (isset($_GET['edit_id'])) {
    $edit_id = intval($_GET['edit_id']);
    $e_stmt = $conn->prepare("SELECT * FROM teachers WHERE id = ?");
    $e_stmt->bind_param("i", $edit_id);
    $e_stmt->execute();
    $edit_teacher = $e_stmt->get_result()->fetch_assoc();
    $e_stmt->close();
}

// 4. READ & SEARCH TEACHERS
$search = "";
if (isset($_GET['search']) && !empty(trim($_GET['search']))) {
    $search = trim($_GET['search']);
    $search_param = "%$search%";
    $sql = $conn->prepare("SELECT * FROM teachers WHERE full_name LIKE ? OR staff_id LIKE ? OR subject_taught LIKE ? ORDER BY id DESC");
    $sql->bind_param("sss", $search_param, $search_param, $search_param);
    $sql->execute();
    $teachers_result = $sql->get_result();
} else {
    $teachers_result = $conn->query("SELECT * FROM teachers ORDER BY id DESC");
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Teachers | Secondary School SMS</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        body { display: flex; background-color: lightskyblue; min-height: 100vh; }
        .sidebar { width: 250px; background: #1e3c72; color: white; padding: 20px; display: flex; flex-direction: column; justify-content: space-between; }
        .sidebar h2 { text-align: center; margin-bottom: 25px; font-size: 20px; border-bottom: 1px solid rgba(255,255,255,0.2); padding-bottom: 15px; }
        .sidebar ul { list-style: none; }
        .sidebar ul li { margin-bottom: 10px; }
        .sidebar ul li a { color: white; text-decoration: none; display: block; padding: 9px 15px; border-radius: 5px; font-size: 14px; transition: background 0.3s; }
        .sidebar ul li a:hover, .sidebar ul li a.active { background: #2a5298; }
        .logout-btn { background: #dc3545; color: white; text-align: center; padding: 10px; border-radius: 5px; text-decoration: none; font-weight: bold; margin-top: 15px; }
        .main-content { flex: 1; padding: 30px; }
        .topbar { background: white; padding: 15px 25px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.05); display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; }
        .alert { padding: 12px 15px; border-radius: 5px; margin-bottom: 20px; font-size: 14px; }
        .alert.success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert.error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .card-box { background: white; padding: 25px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); margin-bottom: 25px; }
        .card-box h3 { color: #1e3c72; margin-bottom: 15px; border-bottom: 2px solid #f4f6f9; padding-bottom: 10px; }
        .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; }
        .form-group label { display: block; margin-bottom: 5px; font-size: 13px; font-weight: 600; color: #333; }
        .form-group input, .form-group select { width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 5px; font-size: 14px; }
        .btn-submit { margin-top: 15px; padding: 10px 25px; background: #28a745; color: white; border: none; border-radius: 5px; font-weight: bold; cursor: pointer; }
        .table-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; flex-wrap: wrap; gap: 10px; }
        .search-box input { padding: 8px 12px; border: 1px solid #ccc; border-radius: 5px; width: 250px; }
        .search-box button { padding: 8px 15px; background: #1e3c72; color: white; border: none; border-radius: 5px; cursor: pointer; }
        table { width: 100%; border-collapse: collapse; }
        table th, table td { padding: 12px; text-align: left; border-bottom: 1px solid #eee; font-size: 14px; }
        table th { background: #1e3c72; color: white; }
        .btn-edit { background: #007bff; color: white; padding: 5px 10px; text-decoration: none; border-radius: 4px; font-size: 12px; margin-right: 4px; }
        .btn-delete { background: #dc3545; color: white; padding: 5px 10px; text-decoration: none; border-radius: 4px; font-size: 12px; }
    </style>
</head>
<body>

    <div class="sidebar">
        <div>
            <h2>School SMS</h2>
            <ul>
                <li><a href="admin_dashboard.php">Dashboard</a></li>
                <li><a href="manage_students.php">Students</a></li>
                <li><a href="manage_teachers.php" class="active">Teachers</a></li>
                <li><a href="manage_exams.php">Exams & Results</a></li>
                <li><a href="manage_fees.php">Fee Payments</a></li>
                <li><a href="manage_attendance.php">Attendance</a></li>
                <li><a href="manage_notices.php">Notice Board</a></li>
                <li><a href="manage_library.php">Library</a></li>
                <li><a href="manage_discipline.php">Discipline</a></li>
                <li><a href="change_password.php">Change Password</a></li>
            </ul>
        </div>
        <a href="logout.php" class="logout-btn">Logout</a>
    </div>

    <div class="main-content">
        <div class="topbar">
            <h3>Teachers Management</h3>
            <span>Admin: <strong><?php echo htmlspecialchars($_SESSION['full_name']); ?></strong></span>
        </div>

        <?php echo $message; ?>

        <div class="card-box" style="<?php echo $edit_teacher ? 'border: 2px solid #007bff;' : ''; ?>">
            <h3 style="<?php echo $edit_teacher ? 'color:#007bff;' : ''; ?>">
                <?php echo $edit_teacher ? 'Edit Teacher Information' : 'Register New Teacher'; ?>
            </h3>
            <form method="POST" action="manage_teachers.php">
                <?php if ($edit_teacher): ?>
                    <input type="hidden" name="teacher_id" value="<?php echo $edit_teacher['id']; ?>">
                <?php endif; ?>
                <div class="form-grid">
                    <div class="form-group">
                        <label>Staff ID</label>
                        <input type="text" name="staff_id" value="<?php echo $edit_teacher ? htmlspecialchars($edit_teacher['staff_id']) : ''; ?>" <?php echo $edit_teacher ? 'readonly style="background:#eee;"' : 'placeholder="e.g., TCH/001/2026" required'; ?>>
                    </div>
                    <div class="form-group">
                        <label>Full Name</label>
                        <input type="text" name="full_name" value="<?php echo $edit_teacher ? htmlspecialchars($edit_teacher['full_name']) : ''; ?>" placeholder="e.g., Mr. Baraka Mushi" required>
                    </div>
                    <div class="form-group">
                        <label>Gender</label>
                        <select name="gender" required>
                            <option value="Male" <?php echo ($edit_teacher && $edit_teacher['gender'] === 'Male') ? 'selected' : ''; ?>>Male</option>
                            <option value="Female" <?php echo ($edit_teacher && $edit_teacher['gender'] === 'Female') ? 'selected' : ''; ?>>Female</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Subject Taught</label>
                        <select name="subject_taught" required>
                            <?php
                            $subjects = ['Mathematics', 'English', 'Kiswahili', 'Physics', 'Chemistry', 'Biology', 'Geography', 'History', 'Civics', 'Computer / ICS'];
                            foreach ($subjects as $sub) {
                                $sel = ($edit_teacher && $edit_teacher['subject_taught'] === $sub) ? 'selected' : '';
                                echo "<option value='$sub' $sel>$sub</option>";
                            }
                            ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Phone Number</label>
                        <input type="text" name="phone" value="<?php echo $edit_teacher ? htmlspecialchars($edit_teacher['phone']) : ''; ?>" placeholder="e.g., 0754123456" required>
                    </div>
                </div>
                <?php if ($edit_teacher): ?>
                    <button type="submit" name="update_teacher" class="btn-submit" style="background:#007bff;">Update Teacher</button>
                    <a href="manage_teachers.php" style="margin-left:15px; color:#dc3545; font-size:14px;">Cancel</a>
                <?php else: ?>
                    <button type="submit" name="add_teacher" class="btn-submit">+ Register Teacher</button>
                <?php endif; ?>
            </form>
        </div>

        <div class="card-box">
            <div class="table-header">
                <h3>Registered Teachers List</h3>
                <form method="GET" action="" class="search-box">
                    <input type="text" name="search" placeholder="Search name, staff ID, or subject..." value="<?php echo htmlspecialchars($search); ?>">
                    <button type="submit">Search</button>
                    <?php if($search !== ""): ?>
                        <a href="manage_teachers.php" style="margin-left:5px; font-size:13px; color:#dc3545;">Clear</a>
                    <?php endif; ?>
                </form>
            </div>

            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Staff ID</th>
                        <th>Full Name</th>
                        <th>Gender</th>
                        <th>Subject</th>
                        <th>Phone Number</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($teachers_result->num_rows > 0): ?>
                        <?php $sn = 1; while ($row = $teachers_result->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo $sn++; ?></td>
                                <td><strong><?php echo htmlspecialchars($row['staff_id']); ?></strong></td>
                                <td><?php echo htmlspecialchars($row['full_name']); ?></td>
                                <td><?php echo htmlspecialchars($row['gender']); ?></td>
                                <td><?php echo htmlspecialchars($row['subject_taught']); ?></td>
                                <td><?php echo htmlspecialchars($row['phone']); ?></td>
                                <td>
                                    <a href="manage_teachers.php?edit_id=<?php echo $row['id']; ?>" class="btn-edit">Edit</a>
                                    <a href="manage_teachers.php?delete_id=<?php echo $row['id']; ?>" class="btn-delete" onclick="return confirm('Delete this teacher record?');">Delete</a>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr><td colspan="7" style="text-align:center; color:#777;">No teachers registered yet.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</body>
</html>
