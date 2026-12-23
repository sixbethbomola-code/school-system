<?php
session_start();
require 'db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'academic') {
    header("Location: index.html");
    exit();
}

$message = "";

// 1. APPROVE INDIVIDUAL RESULT
if (isset($_GET['approve_id'])) {
    $app_id = intval($_GET['approve_id']);
    $stmt = $conn->prepare("UPDATE exams SET status = 'Approved' WHERE id = ?");
    $stmt->bind_param("i", $app_id);
    if ($stmt->execute()) {
        $message = "<div class='alert success'>Exam result approved officially!</div>";
    }
    $stmt->close();
}

// APPROVE ALL PENDING RESULTS
if (isset($_POST['approve_all'])) {
    $conn->query("UPDATE exams SET status = 'Approved' WHERE status = 'Pending'");
    $message = "<div class='alert success'>All pending exam results have been approved!</div>";
}

// 2. SAVE ACADEMIC MASTER COMMENT FOR STUDENT
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['save_comment'])) {
    $student_id = intval($_POST['student_id']);
    $academic_comment = trim($_POST['academic_comment']);

    $c_stmt = $conn->prepare("UPDATE students SET academic_comment = ? WHERE id = ?");
    $c_stmt->bind_param("si", $academic_comment, $student_id);
    if ($c_stmt->execute()) {
        $message = "<div class='alert success'>Academic Master's comment saved and will appear on the student's report card!</div>";
    }
    $c_stmt->close();
}

// 3. ADD CLASS TIMETABLE
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['add_timetable'])) {
    $class_level = $_POST['class_level'];
    $day_of_week = $_POST['day_of_week'];
    $time_slot = trim($_POST['time_slot']);
    $subject = trim($_POST['subject']);
    $teacher_name = trim($_POST['teacher_name']);

    $t_stmt = $conn->prepare("INSERT INTO timetable (class_level, day_of_week, time_slot, subject, teacher_name) VALUES (?, ?, ?, ?, ?)");
    $t_stmt->bind_param("sssss", $class_level, $day_of_week, $time_slot, $subject, $teacher_name);
    if ($t_stmt->execute()) {
        $message = "<div class='alert success'>Class session added to $class_level timetable!</div>";
    }
    $t_stmt->close();
}

$pending_count = $conn->query("SELECT COUNT(*) AS c FROM exams WHERE status = 'Pending'")->fetch_assoc()['c'];
$approved_count = $conn->query("SELECT COUNT(*) AS c FROM exams WHERE status = 'Approved'")->fetch_assoc()['c'];

// TOP PERFORMERS (Average >= 50%)
$top_performers = $conn->query("
    SELECT students.id, students.reg_number, students.full_name, students.class_level,
           ROUND(AVG(exams.marks), 1) AS avg_marks
    FROM students JOIN exams ON students.id = exams.student_id
    GROUP BY students.id HAVING avg_marks >= 50 ORDER BY avg_marks DESC LIMIT 10
");

// FAILED STUDENTS (Average < 45%)
$failed_students = $conn->query("
    SELECT students.id, students.reg_number, students.full_name, students.class_level,
           ROUND(AVG(exams.marks), 1) AS avg_marks
    FROM students JOIN exams ON students.id = exams.student_id
    GROUP BY students.id HAVING avg_marks < 45 ORDER BY avg_marks ASC
");

$all_students = $conn->query("SELECT id, reg_number, full_name, class_level FROM students ORDER BY full_name ASC");
$teachers_list = $conn->query("SELECT full_name, subject_taught FROM teachers ORDER BY full_name ASC");

$exams_result = $conn->query("SELECT exams.*, students.reg_number, students.full_name, students.class_level 
                              FROM exams JOIN students ON exams.student_id = students.id 
                              ORDER BY exams.status ASC, exams.id DESC");

$timetable_result = $conn->query("SELECT * FROM timetable ORDER BY FIELD(day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'), time_slot ASC");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Academic Master Portal | Secondary School SMS</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        body { background-color: lightskyblue; padding: 20px; }
        .container { max-width: 1150px; margin: 0 auto; }
        .header-bar {
            background: #1e3c72; color: white; padding: 20px 25px; border-radius: 8px;
            display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; flex-wrap: wrap; gap: 10px;
        }
        .btn-logout { background: #dc3545; color: white; text-decoration: none; padding: 8px 15px; border-radius: 5px; font-weight: bold; font-size: 14px; }
        .cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 20px; margin-bottom: 25px; }
        .card { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); border-left: 5px solid #ffc107; }
        .card h4 { color: #666; font-size: 14px; margin-bottom: 8px; }
        .card p { font-size: 26px; font-weight: bold; color: #1e3c72; }
        .alert { padding: 12px 15px; border-radius: 5px; margin-bottom: 20px; font-size: 14px; }
        .alert.success { background: #d4edda; color: #155724; }
        .card-box { background: white; padding: 25px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); margin-bottom: 25px; }
        .card-box h3 { color: #1e3c72; margin-bottom: 15px; border-bottom: 2px solid #f4f6f9; padding-bottom: 10px; }
        .two-cols { display: grid; grid-template-columns: repeat(auto-fit, minmax(450px, 1fr)); gap: 20px; margin-bottom: 25px; }
        .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 15px; }
        .form-group label { display: block; margin-bottom: 5px; font-size: 13px; font-weight: 600; }
        .form-group input, .form-group select { width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 5px; font-size: 14px; }
        .btn-green { background: #28a745; color: white; border: none; padding: 10px 20px; border-radius: 5px; cursor: pointer; font-weight: bold; margin-top: 15px; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        table th, table td { padding: 10px; text-align: left; border-bottom: 1px solid #eee; font-size: 13px; }
        table th { background: #1e3c72; color: white; }
        .badge { padding: 4px 10px; border-radius: 12px; font-size: 11px; font-weight: bold; color: white; }
        .st-Pending { background: #ffc107; color: #333; }
        .st-Approved { background: #28a745; }
        .btn-approve { background: #007bff; color: white; padding: 5px 10px; text-decoration: none; border-radius: 4px; font-size: 12px; }
    </style>
</head>
<body>

<div class="container">
    <div class="header-bar">
        <div>
            <h2>Academic Master Portal</h2>
            <p>Welcome, <strong><?php echo htmlspecialchars($_SESSION['full_name']); ?></strong></p>
        </div>
        <div>
            <a href="manage_notices.php" style="background:#17a2b8; color:white; text-decoration:none; padding:8px 15px; border-radius:5px; font-weight:bold; font-size:14px; margin-right:8px;">Notice Board</a>
            <a href="manage_library.php" style="background:#28a745; color:white; text-decoration:none; padding:8px 15px; border-radius:5px; font-weight:bold; font-size:14px; margin-right:8px;">Library</a>
            <a href="change_password.php" style="background:#ffc107; color:#333; text-decoration:none; padding:8px 15px; border-radius:5px; font-weight:bold; font-size:14px; margin-right:8px;">Change Password</a>
            <a href="logout.php" class="btn-logout">Logout</a>
        </div>
    </div>

    <div class="cards">
        <div class="card">
            <h4>Pending Results Approval</h4>
            <p style="color:#d39e00;"><?php echo $pending_count; ?></p>
        </div>
        <div class="card" style="border-left-color: #28a745;">
            <h4>Approved Results</h4>
            <p style="color:#28a745;"><?php echo $approved_count; ?></p>
        </div>
    </div>

    <?php echo $message; ?>

    <div class="two-cols">
        <div class="card-box" style="margin-bottom:0; border-top: 4px solid #28a745;">
            <h3 style="color:#28a745;">Top Performers (Average >= 50%)</h3>
            <table>
                <thead>
                    <tr>
                        <th>Rank</th>
                        <th>Student</th>
                        <th>Class</th>
                        <th>Average</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($top_performers->num_rows > 0): ?>
                        <?php $rank = 1; while ($top = $top_performers->fetch_assoc()): ?>
                            <tr>
                                <td><strong>#<?php echo $rank++; ?></strong></td>
                                <td><?php echo htmlspecialchars($top['full_name'] . " (" . $top['reg_number'] . ")"); ?></td>
                                <td><?php echo htmlspecialchars($top['class_level']); ?></td>
                                <td><strong style="color:#28a745;"><?php echo $top['avg_marks']; ?>%</strong></td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr><td colspan="4" style="text-align:center; color:#777;">No students with an average of 50% or above yet.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="card-box" style="margin-bottom:0; border-top: 4px solid #dc3545;">
            <h3 style="color:#dc3545;">Underperforming Students (Average < 45%)</h3>
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Student</th>
                        <th>Class</th>
                        <th>Average</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($failed_students->num_rows > 0): ?>
                        <?php $f_sn = 1; while ($fail = $failed_students->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo $f_sn++; ?></td>
                                <td><?php echo htmlspecialchars($fail['full_name'] . " (" . $fail['reg_number'] . ")"); ?></td>
                                <td><?php echo htmlspecialchars($fail['class_level']); ?></td>
                                <td><strong style="color:#dc3545;"><?php echo $fail['avg_marks']; ?>%</strong></td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr><td colspan="4" style="text-align:center; color:#777;">No failed students recorded currently.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card-box">
        <h3>Post Academic Master's Remarks on Student Report</h3>
        <form method="POST">
            <div class="form-grid">
                <div class="form-group">
                    <label>Select Student</label>
                    <select name="student_id" required>
                        <option value="">-- Select Student --</option>
                        <?php while ($st = $all_students->fetch_assoc()): ?>
                            <option value="<?php echo $st['id']; ?>">
                                <?php echo htmlspecialchars($st['reg_number'] . " - " . $st['full_name'] . " (" . $st['class_level'] . ")"); ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="form-group" style="grid-column: span 2;">
                    <label>Academic Remarks (Congratulatory or Advisory Note)</label>
                    <input type="text" name="academic_comment" placeholder="e.g., Excellent performance, keep up the good work! OR Put more effort into science subjects." required>
                </div>
            </div>
            <button type="submit" name="save_comment" class="btn-green">+ Post Remarks to Report</button>
        </form>
    </div>

    <div class="card-box">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
            <h3>Examination Results Verification & Approval</h3>
            <?php if ($pending_count > 0): ?>
                <form method="POST"><button type="submit" name="approve_all" class="btn-green" style="margin:0;">Approve All Pending</button></form>
            <?php endif; ?>
        </div>
        <table>
            <thead>
                <tr>
                    <th>Student</th>
                    <th>Class</th>
                    <th>Subject</th>
                    <th>Term</th>
                    <th>Marks</th>
                    <th>Grade</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php while ($ex = $exams_result->fetch_assoc()): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($ex['full_name'] . " (" . $ex['reg_number'] . ")"); ?></td>
                        <td><?php echo htmlspecialchars($ex['class_level']); ?></td>
                        <td><?php echo htmlspecialchars($ex['subject']); ?></td>
                        <td><?php echo htmlspecialchars($ex['exam_term']); ?></td>
                        <td><strong><?php echo $ex['marks']; ?>%</strong></td>
                        <td><strong><?php echo $ex['grade']; ?></strong></td>
                        <td><span class="badge st-<?php echo $ex['status']; ?>"><?php echo $ex['status']; ?></span></td>
                        <td>
                            <?php if ($ex['status'] === 'Pending'): ?>
                                <a href="academic_dashboard.php?approve_id=<?php echo $ex['id']; ?>" class="btn-approve">Approve</a>
                            <?php else: ?>
                                <span style="color:#28a745; font-size:12px;">Approved</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>

    <div class="card-box">
        <h3>Manage Class Timetable</h3>
        <form method="POST">
            <div class="form-grid">
                <div class="form-group">
                    <label>Class Level</label>
                    <select name="class_level" required>
                        <option value="Form 1">Form 1</option>
                        <option value="Form 2">Form 2</option>
                        <option value="Form 3">Form 3</option>
                        <option value="Form 4">Form 4</option>
                        <option value="Form 5">Form 5</option>
                        <option value="Form 6">Form 6</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Day of Week</label>
                    <select name="day_of_week" required>
                        <option value="Monday">Monday</option>
                        <option value="Tuesday">Tuesday</option>
                        <option value="Wednesday">Wednesday</option>
                        <option value="Thursday">Thursday</option>
                        <option value="Friday">Friday</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Time Slot</label>
                    <input type="text" name="time_slot" placeholder="e.g., 08:00 - 09:20" required>
                </div>
                <div class="form-group">
                    <label>Subject</label>
                    <input type="text" name="subject" placeholder="e.g., Mathematics" required>
                </div>
                <div class="form-group">
                    <label>Teacher</label>
                    <select name="teacher_name" required>
                        <option value="">-- Select Teacher --</option>
                        <?php while ($t = $teachers_list->fetch_assoc()): ?>
                            <option value="<?php echo htmlspecialchars($t['full_name']); ?>">
                                <?php echo htmlspecialchars($t['full_name'] . " (" . $t['subject_taught'] . ")"); ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>
            </div>
            <button type="submit" name="add_timetable" class="btn-green">+ Add to Timetable</button>
        </form>

        <table style="margin-top:20px;">
            <thead>
                <tr>
                    <th>Day</th>
                    <th>Time</th>
                    <th>Class</th>
                    <th>Subject</th>
                    <th>Teacher</th>
                </tr>
            </thead>
            <tbody>
                <?php while ($tt = $timetable_result->fetch_assoc()): ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars($tt['day_of_week']); ?></strong></td>
                        <td><?php echo htmlspecialchars($tt['time_slot']); ?></td>
                        <td><?php echo htmlspecialchars($tt['class_level']); ?></td>
                        <td><?php echo htmlspecialchars($tt['subject']); ?></td>
                        <td><?php echo htmlspecialchars($tt['teacher_name']); ?></td>
                    </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>
</div>

</body>
</html>
