<?php
session_start();
require 'db.php';

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'teacher'])) {
    header("Location: index.html");
    exit();
}

$role = $_SESSION['role'];
$recorded_by = $_SESSION['full_name'];
$message = "";

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['save_attendance'])) {
    $attendance_date = $_POST['attendance_date'];
    $statuses = $_POST['status'] ?? [];

    if (!empty($statuses)) {
        $stmt = $conn->prepare("INSERT INTO attendance (student_id, attendance_date, status, recorded_by) 
                                VALUES (?, ?, ?, ?) 
                                ON DUPLICATE KEY UPDATE status = VALUES(status), recorded_by = VALUES(recorded_by)");
        foreach ($statuses as $student_id => $status) {
            $st_id = intval($student_id);
            $stmt->bind_param("isss", $st_id, $attendance_date, $status, $recorded_by);
            $stmt->execute();
        }
        $stmt->close();
        $message = "<div class='alert success'>Attendance for <strong>$attendance_date</strong> saved successfully!</div>";
    }
}

$selected_class = $_GET['class_level'] ?? 'Form 1';
$selected_date = $_GET['attendance_date'] ?? date('Y-m-d');

$st_stmt = $conn->prepare("
    SELECT students.id, students.reg_number, students.full_name, students.gender, attendance.status AS current_status
    FROM students
    LEFT JOIN attendance ON students.id = attendance.student_id AND attendance.attendance_date = ?
    WHERE students.class_level = ?
    ORDER BY students.full_name ASC
");
$st_stmt->bind_param("ss", $selected_date, $selected_class);
$st_stmt->execute();
$students_result = $st_stmt->get_result();

$history_result = $conn->query("
    SELECT attendance.*, students.reg_number, students.full_name, students.class_level 
    FROM attendance JOIN students ON attendance.student_id = students.id 
    ORDER BY attendance.attendance_date DESC, students.full_name ASC LIMIT 30
");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance Management | Secondary School SMS</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        body { background-color: lightskyblue; padding: 20px; }
        .container { max-width: 1050px; margin: 0 auto; }
        .header-bar {
            background: #1e3c72; color: white; padding: 20px 25px; border-radius: 8px;
            display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; flex-wrap: wrap; gap: 10px;
        }
        .btn-back { background: #17a2b8; color: white; text-decoration: none; padding: 8px 15px; border-radius: 5px; font-weight: bold; font-size: 14px; }
        .btn-logout { background: #dc3545; color: white; text-decoration: none; padding: 8px 15px; border-radius: 5px; font-weight: bold; font-size: 14px; }
        .alert { padding: 12px 15px; border-radius: 5px; margin-bottom: 20px; font-size: 14px; }
        .alert.success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .card-box { background: white; padding: 25px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); margin-bottom: 25px; }
        .card-box h3 { color: #1e3c72; margin-bottom: 15px; border-bottom: 2px solid #f4f6f9; padding-bottom: 10px; }
        .filter-bar { display: flex; gap: 15px; align-items: flex-end; flex-wrap: wrap; margin-bottom: 20px; }
        .filter-group label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 5px; }
        .filter-group select, .filter-group input { padding: 9px 12px; border: 1px solid #ccc; border-radius: 5px; font-size: 14px; }
        .btn-filter { background: #1e3c72; color: white; border: none; padding: 10px 20px; border-radius: 5px; cursor: pointer; font-weight: bold; }
        .btn-save { background: #28a745; color: white; border: none; padding: 12px 25px; border-radius: 5px; cursor: pointer; font-weight: bold; margin-top: 15px; font-size: 15px; }
        table { width: 100%; border-collapse: collapse; }
        table th, table td { padding: 12px; text-align: left; border-bottom: 1px solid #eee; font-size: 14px; }
        table th { background: #1e3c72; color: white; }
        .radio-group { display: flex; gap: 15px; }
        .radio-group label { cursor: pointer; font-weight: 600; font-size: 13px; }
        .badge { padding: 4px 10px; border-radius: 12px; font-size: 12px; font-weight: bold; color: white; }
        .st-Present { background: #28a745; }
        .st-Absent { background: #dc3545; }
        .st-Permission { background: #ffc107; color: #333; }
    </style>
</head>
<body>

<div class="container">
    <div class="header-bar">
        <div>
            <h2>Student Attendance Management</h2>
            <p>User: <strong><?php echo htmlspecialchars($recorded_by); ?></strong> (<?php echo ucfirst($role); ?>)</p>
        </div>
        <div style="display:flex; gap:10px;">
            <a href="<?php echo ($role === 'admin') ? 'admin_dashboard.php' : 'teacher_dashboard.php'; ?>" class="btn-back">Back to Dashboard</a>
            <a href="logout.php" class="btn-logout">Logout</a>
        </div>
    </div>

    <?php echo $message; ?>

    <div class="card-box">
        <h3>Select Class and Date for Roll Call</h3>
        <form method="GET" action="" class="filter-bar">
            <div class="filter-group">
                <label>Class Level</label>
                <select name="class_level">
                    <?php
                    $classes = ['Form 1', 'Form 2', 'Form 3', 'Form 4', 'Form 5', 'Form 6'];
                    foreach ($classes as $cls) {
                        $sel = ($selected_class === $cls) ? 'selected' : '';
                        echo "<option value='$cls' $sel>$cls</option>";
                    }
                    ?>
                </select>
            </div>
            <div class="filter-group">
                <label>Date</label>
                <input type="date" name="attendance_date" value="<?php echo htmlspecialchars($selected_date); ?>" required>
            </div>
            <button type="submit" class="btn-filter">Load Students</button>
        </form>

        <?php if ($students_result->num_rows > 0): ?>
            <form method="POST" action="">
                <input type="hidden" name="attendance_date" value="<?php echo htmlspecialchars($selected_date); ?>">
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Reg No</th>
                            <th>Student Name</th>
                            <th>Gender</th>
                            <th>Attendance Status (<?php echo htmlspecialchars($selected_date); ?>)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $sn = 1; while ($st = $students_result->fetch_assoc()): 
                            $curr = $st['current_status'] ?? 'Present';
                        ?>
                            <tr>
                                <td><?php echo $sn++; ?></td>
                                <td><strong><?php echo htmlspecialchars($st['reg_number']); ?></strong></td>
                                <td><?php echo htmlspecialchars($st['full_name']); ?></td>
                                <td><?php echo htmlspecialchars($st['gender']); ?></td>
                                <td>
                                    <div class="radio-group">
                                        <label style="color:#28a745;">
                                            <input type="radio" name="status[<?php echo $st['id']; ?>]" value="Present" <?php echo ($curr === 'Present') ? 'checked' : ''; ?>> Present
                                        </label>
                                        <label style="color:#dc3545;">
                                            <input type="radio" name="status[<?php echo $st['id']; ?>]" value="Absent" <?php echo ($curr === 'Absent') ? 'checked' : ''; ?>> Absent
                                        </label>
                                        <label style="color:#d39e00;">
                                            <input type="radio" name="status[<?php echo $st['id']; ?>]" value="Permission" <?php echo ($curr === 'Permission') ? 'checked' : ''; ?>> Permission
                                        </label>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
                <button type="submit" name="save_attendance" class="btn-save">+ Save Attendance for <?php echo htmlspecialchars($selected_class); ?></button>
            </form>
        <?php else: ?>
            <p style="color:#777; text-align:center; padding:20px;">No students registered in <strong><?php echo htmlspecialchars($selected_class); ?></strong>.</p>
        <?php endif; ?>
    </div>

    <div class="card-box">
        <h3>Recent Attendance Logs</h3>
        <table>
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Student</th>
                    <th>Class</th>
                    <th>Status</th>
                    <th>Recorded By</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($history_result->num_rows > 0): ?>
                    <?php while ($h = $history_result->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($h['attendance_date']); ?></td>
                            <td><?php echo htmlspecialchars($h['full_name'] . " (" . $h['reg_number'] . ")"); ?></td>
                            <td><?php echo htmlspecialchars($h['class_level']); ?></td>
                            <td><span class="badge st-<?php echo $h['status']; ?>"><?php echo $h['status']; ?></span></td>
                            <td><?php echo htmlspecialchars($h['recorded_by']); ?></td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan="5" style="text-align:center; color:#777;">No attendance records found.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

</body>
</html>
