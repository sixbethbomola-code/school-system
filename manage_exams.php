<?php
session_start();
require 'db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: index.html");
    exit();
}

$message = "";

function calculateGrade($marks) {
    if ($marks >= 75) return ['A', 'Excellent'];
    if ($marks >= 65) return ['B', 'Very Good'];
    if ($marks >= 45) return ['C', 'Good'];
    if ($marks >= 30) return ['D', 'Satisfactory'];
    return ['F', 'Fail'];
}

// 1. ADD MARKS
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['add_marks'])) {
    $student_id = intval($_POST['student_id']);
    $subject = trim($_POST['subject']);
    $exam_term = trim($_POST['exam_term']);
    $marks = intval($_POST['marks']);

    if ($marks < 0 || $marks > 100) {
        $message = "<div class='alert error'>Marks must be between 0 and 100!</div>";
    } else {
        list($grade, $remarks) = calculateGrade($marks);
        $check = $conn->prepare("SELECT id FROM exams WHERE student_id = ? AND subject = ? AND exam_term = ?");
        $check->bind_param("iss", $student_id, $subject, $exam_term);
        $check->execute();
        $check->store_result();

        if ($check->num_rows > 0) {
            $message = "<div class='alert error'>Marks for this subject and exam term have already been recorded for this student!</div>";
        } else {
            $stmt = $conn->prepare("INSERT INTO exams (student_id, subject, exam_term, marks, grade, remarks) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("ississ", $student_id, $subject, $exam_term, $marks, $grade, $remarks);
            if ($stmt->execute()) {
                $message = "<div class='alert success'>Marks saved successfully! Grade: <strong>$grade ($remarks)</strong></div>";
            }
            $stmt->close();
        }
        $check->close();
    }
}

// 2. UPDATE MARKS (EDIT)
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_marks'])) {
    $exam_id = intval($_POST['exam_id']);
    $marks = intval($_POST['marks']);
    $exam_term = trim($_POST['exam_term']);

    if ($marks < 0 || $marks > 100) {
        $message = "<div class='alert error'>Marks must be between 0 and 100!</div>";
    } else {
        list($grade, $remarks) = calculateGrade($marks);
        $upd = $conn->prepare("UPDATE exams SET exam_term = ?, marks = ?, grade = ?, remarks = ? WHERE id = ?");
        $upd->bind_param("sissi", $exam_term, $marks, $grade, $remarks, $exam_id);
        if ($upd->execute()) {
            $message = "<div class='alert success'>Exam marks updated! New Grade: <strong>$grade ($remarks)</strong></div>";
        }
        $upd->close();
    }
}

// 3. DELETE MARKS
if (isset($_GET['delete_id'])) {
    $delete_id = intval($_GET['delete_id']);
    $del_stmt = $conn->prepare("DELETE FROM exams WHERE id = ?");
    $del_stmt->bind_param("i", $delete_id);
    if ($del_stmt->execute()) {
        $message = "<div class='alert success'>Exam record deleted successfully!</div>";
    }
    $del_stmt->close();
}

$edit_exam = null;
if (isset($_GET['edit_id'])) {
    $edit_id = intval($_GET['edit_id']);
    $e_stmt = $conn->prepare("SELECT exams.*, students.full_name, students.reg_number FROM exams JOIN students ON exams.student_id = students.id WHERE exams.id = ?");
    $e_stmt->bind_param("i", $edit_id);
    $e_stmt->execute();
    $edit_exam = $e_stmt->get_result()->fetch_assoc();
    $e_stmt->close();
}

$students_list = $conn->query("SELECT id, reg_number, full_name, class_level FROM students ORDER BY full_name ASC");

$search = "";
if (isset($_GET['search']) && !empty(trim($_GET['search']))) {
    $search = trim($_GET['search']);
    $search_param = "%$search%";
    $sql = $conn->prepare("SELECT exams.*, students.reg_number, students.full_name, students.class_level 
                           FROM exams JOIN students ON exams.student_id = students.id 
                           WHERE students.full_name LIKE ? OR students.reg_number LIKE ? OR exams.subject LIKE ? 
                           ORDER BY exams.id DESC");
    $sql->bind_param("sss", $search_param, $search_param, $search_param);
    $sql->execute();
    $exams_result = $sql->get_result();
} else {
    $exams_result = $conn->query("SELECT exams.*, students.reg_number, students.full_name, students.class_level 
                                  FROM exams JOIN students ON exams.student_id = students.id 
                                  ORDER BY exams.id DESC");
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Exams & Results | Secondary School SMS</title>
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
        .alert.success { background: #d4edda; color: #155724; }
        .alert.error { background: #f8d7da; color: #721c24; }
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
        .badge { padding: 4px 10px; border-radius: 12px; font-weight: bold; font-size: 12px; color: white; }
        .grade-A { background: #28a745; }
        .grade-B { background: #17a2b8; }
        .grade-C { background: #007bff; }
        .grade-D { background: #ffc107; color: #333; }
        .grade-F { background: #dc3545; }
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
                <li><a href="manage_teachers.php">Teachers</a></li>
                <li><a href="manage_exams.php" class="active">Exams & Results</a></li>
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
            <h3>Examinations & Results Management</h3>
            <span>Admin: <strong><?php echo htmlspecialchars($_SESSION['full_name']); ?></strong></span>
        </div>

        <?php echo $message; ?>

        <div class="card-box" style="<?php echo $edit_exam ? 'border: 2px solid #007bff;' : ''; ?>">
            <h3 style="<?php echo $edit_exam ? 'color:#007bff;' : ''; ?>">
                <?php echo $edit_exam ? 'Edit Exam Marks: ' . htmlspecialchars($edit_exam['full_name']) : 'Enter Examination Marks'; ?>
            </h3>
            <form method="POST" action="manage_exams.php">
                <?php if ($edit_exam): ?>
                    <input type="hidden" name="exam_id" value="<?php echo $edit_exam['id']; ?>">
                    <div class="form-grid">
                        <div class="form-group">
                            <label>Student</label>
                            <input type="text" value="<?php echo htmlspecialchars($edit_exam['reg_number'] . " - " . $edit_exam['full_name']); ?>" readonly style="background:#eee;">
                        </div>
                        <div class="form-group">
                            <label>Subject</label>
                            <input type="text" value="<?php echo htmlspecialchars($edit_exam['subject']); ?>" readonly style="background:#eee;">
                        </div>
                        <div class="form-group">
                            <label>Exam Term</label>
                            <select name="exam_term" required>
                                <?php
                                $terms = ['Mid-Term 1', 'Terminal Exam', 'Mid-Term 2', 'Annual Exam'];
                                foreach ($terms as $t) {
                                    $sel = ($edit_exam['exam_term'] === $t) ? 'selected' : '';
                                    echo "<option value='$t' $sel>$t</option>";
                                }
                                ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>New Marks (0 - 100)</label>
                            <input type="number" name="marks" min="0" max="100" value="<?php echo $edit_exam['marks']; ?>" required>
                        </div>
                    </div>
                    <button type="submit" name="update_marks" class="btn-submit" style="background:#007bff;">Update Marks</button>
                    <a href="manage_exams.php" style="margin-left:15px; color:#dc3545; font-size:14px;">Cancel</a>
                <?php else: ?>
                    <div class="form-grid">
                        <div class="form-group">
                            <label>Select Student</label>
                            <select name="student_id" required>
                                <option value="">-- Select Student --</option>
                                <?php while ($st = $students_list->fetch_assoc()): ?>
                                    <option value="<?php echo $st['id']; ?>">
                                        <?php echo htmlspecialchars($st['reg_number'] . " - " . $st['full_name'] . " (" . $st['class_level'] . ")"); ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Subject</label>
                            <select name="subject" required>
                                <option value="">-- Select Subject --</option>
                                <option value="Basic Mathematics">Basic Mathematics</option>
                                <option value="English Language">English Language</option>
                                <option value="Kiswahili">Kiswahili</option>
                                <option value="Physics">Physics</option>
                                <option value="Chemistry">Chemistry</option>
                                <option value="Biology">Biology</option>
                                <option value="Geography">Geography</option>
                                <option value="History">History</option>
                                <option value="Civics">Civics</option>
                                <option value="Computer / ICS">Computer / ICS</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Exam Term</label>
                            <select name="exam_term" required>
                                <option value="Mid-Term 1">Mid-Term 1</option>
                                <option value="Terminal Exam">Terminal Exam</option>
                                <option value="Mid-Term 2">Mid-Term 2</option>
                                <option value="Annual Exam">Annual Exam</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Marks (0 - 100)</label>
                            <input type="number" name="marks" min="0" max="100" placeholder="e.g., 78" required>
                        </div>
                    </div>
                    <button type="submit" name="add_marks" class="btn-submit">+ Save Results</button>
                <?php endif; ?>
            </form>
        </div>

        <div class="card-box">
            <div class="table-header">
                <h3>Student Examination Results</h3>
                <form method="GET" action="" class="search-box">
                    <input type="text" name="search" placeholder="Search name, reg no, or subject..." value="<?php echo htmlspecialchars($search); ?>">
                    <button type="submit">Search</button>
                    <?php if($search !== ""): ?>
                        <a href="manage_exams.php" style="margin-left:5px; font-size:13px; color:#dc3545;">Clear</a>
                    <?php endif; ?>
                </form>
            </div>

            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Reg No</th>
                        <th>Student Name</th>
                        <th>Class</th>
                        <th>Subject</th>
                        <th>Term</th>
                        <th>Marks</th>
                        <th>Grade</th>
                        <th>Remarks</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($exams_result->num_rows > 0): ?>
                        <?php $sn = 1; while ($row = $exams_result->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo $sn++; ?></td>
                                <td><strong><?php echo htmlspecialchars($row['reg_number']); ?></strong></td>
                                <td><?php echo htmlspecialchars($row['full_name']); ?></td>
                                <td><?php echo htmlspecialchars($row['class_level']); ?></td>
                                <td><?php echo htmlspecialchars($row['subject']); ?></td>
                                <td><?php echo htmlspecialchars($row['exam_term']); ?></td>
                                <td><strong><?php echo $row['marks']; ?>%</strong></td>
                                <td><span class="badge grade-<?php echo $row['grade']; ?>"><?php echo $row['grade']; ?></span></td>
                                <td><?php echo htmlspecialchars($row['remarks']); ?></td>
                                <td>
                                    <a href="manage_exams.php?edit_id=<?php echo $row['id']; ?>" class="btn-edit">Edit</a>
                                    <a href="manage_exams.php?delete_id=<?php echo $row['id']; ?>" class="btn-delete" onclick="return confirm('Delete this exam record?');">Delete</a>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr><td colspan="10" style="text-align:center; color:#777;">No exam results recorded yet.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</body>
</html>
