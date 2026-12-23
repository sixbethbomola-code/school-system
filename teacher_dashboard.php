<?php
session_start();
require 'db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'teacher') {
    header("Location: index.html");
    exit();
}

$user_id = $_SESSION['user_id'];
$u_stmt = $conn->prepare("SELECT username FROM users WHERE id = ?");
$u_stmt->bind_param("i", $user_id);
$u_stmt->execute();
$staff_id = $u_stmt->get_result()->fetch_assoc()['username'];
$u_stmt->close();

$t_stmt = $conn->prepare("SELECT * FROM teachers WHERE staff_id = ?");
$t_stmt->bind_param("s", $staff_id);
$t_stmt->execute();
$teacher = $t_stmt->get_result()->fetch_assoc();
$t_stmt->close();

$subject_taught = $teacher['subject_taught'] ?? 'General';
$message = "";

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_marks'])) {
    $student_id = intval($_POST['student_id']);
    $subject = trim($_POST['subject']);
    $exam_term = trim($_POST['exam_term']);
    $marks = intval($_POST['marks']);

    if ($marks < 0 || $marks > 100) {
        $message = "<div class='alert error'>Marks must be between 0 and 100!</div>";
    } else {
        if ($marks >= 75) { $grade = 'A'; $remarks = 'Excellent'; }
        elseif ($marks >= 65) { $grade = 'B'; $remarks = 'Very Good'; }
        elseif ($marks >= 45) { $grade = 'C'; $remarks = 'Good'; }
        elseif ($marks >= 30) { $grade = 'D'; $remarks = 'Satisfactory'; }
        else { $grade = 'F'; $remarks = 'Fail'; }

        $check = $conn->prepare("SELECT id FROM exams WHERE student_id = ? AND subject = ? AND exam_term = ?");
        $check->bind_param("iss", $student_id, $subject, $exam_term);
        $check->execute();
        $check->store_result();

        if ($check->num_rows > 0) {
            $message = "<div class='alert error'>Marks for this subject and term have already been submitted!</div>";
        } else {
            $stmt = $conn->prepare("INSERT INTO exams (student_id, subject, exam_term, marks, grade, remarks) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("ississ", $student_id, $subject, $exam_term, $marks, $grade, $remarks);
            if ($stmt->execute()) {
                $message = "<div class='alert success'>Marks submitted successfully! Grade: <strong>$grade ($remarks)</strong></div>";
            } else {
                $message = "<div class='alert error'>Error: " . $conn->error . "</div>";
            }
            $stmt->close();
        }
        $check->close();
    }
}

$students_list = $conn->query("SELECT id, reg_number, full_name, class_level FROM students ORDER BY full_name ASC");

$exams_stmt = $conn->prepare("SELECT exams.*, students.reg_number, students.full_name, students.class_level 
                              FROM exams JOIN students ON exams.student_id = students.id 
                              WHERE exams.subject LIKE ? ORDER BY exams.id DESC");
$sub_param = "%$subject_taught%";
$exams_stmt->bind_param("s", $sub_param);
$exams_stmt->execute();
$exams_result = $exams_stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Teacher Portal | Secondary School SMS</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        body { background-color: lightskyblue; padding: 20px; }
        .container { max-width: 1050px; margin: 0 auto; }
        .header-bar {
            background: #1e3c72; color: white; padding: 20px 25px; border-radius: 8px;
            display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; flex-wrap: wrap; gap: 10px;
        }
        .btn-logout { background: #dc3545; color: white; text-decoration: none; padding: 8px 15px; border-radius: 5px; font-weight: bold; font-size: 14px; }
        .alert { padding: 12px 15px; border-radius: 5px; margin-bottom: 20px; font-size: 14px; }
        .alert.success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert.error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .card-box { background: white; padding: 25px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); margin-bottom: 25px; }
        .card-box h3 { color: #1e3c72; margin-bottom: 15px; border-bottom: 2px solid #f4f6f9; padding-bottom: 10px; }
        .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; }
        .form-group label { display: block; margin-bottom: 5px; font-size: 13px; font-weight: 600; color: #333; }
        .form-group input, .form-group select { width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 5px; font-size: 14px; }
        .btn-submit { margin-top: 15px; padding: 10px 25px; background: #28a745; color: white; border: none; border-radius: 5px; font-weight: bold; cursor: pointer; }
        table { width: 100%; border-collapse: collapse; }
        table th, table td { padding: 12px; text-align: left; border-bottom: 1px solid #eee; font-size: 14px; }
        table th { background: #1e3c72; color: white; }
        .badge { padding: 4px 10px; border-radius: 12px; font-weight: bold; font-size: 12px; color: white; }
        .grade-A { background: #28a745; }
        .grade-B { background: #17a2b8; }
        .grade-C { background: #007bff; }
        .grade-D { background: #ffc107; color: #333; }
        .grade-F { background: #dc3545; }
    </style>
</head>
<body>

<div class="container">
    <div class="header-bar">
        <div>
            <h2>Teacher Portal</h2>
            <p>Welcome, <strong><?php echo htmlspecialchars($_SESSION['full_name']); ?></strong> | Subject: <strong><?php echo htmlspecialchars($subject_taught); ?></strong></p>
        </div>
        <div>
            <a href="manage_attendance.php" style="background:#28a745; color:white; text-decoration:none; padding:8px 15px; border-radius:5px; font-weight:bold; font-size:14px; margin-right:8px;">Take Attendance</a>
            <a href="change_password.php" style="background:#ffc107; color:#333; text-decoration:none; padding:8px 15px; border-radius:5px; font-weight:bold; font-size:14px; margin-right:8px;">Change Password</a>
            <a href="logout.php" class="btn-logout">Logout</a>
        </div>
    </div>

    <!-- School Notice Board -->
    <?php
    $n_query = $conn->query("SELECT * FROM notices WHERE target_audience IN ('All', 'Teachers') ORDER BY id DESC LIMIT 3");
    if ($n_query && $n_query->num_rows > 0):
    ?>
    <div class="card-box" style="border-left: 5px solid #ffc107; background: #fffdf5;">
        <h3 style="color:#d39e00;">School Notice Board</h3>
        <?php while ($n = $n_query->fetch_assoc()): ?>
            <div style="margin-bottom: 12px; padding-bottom: 10px; border-bottom: 1px solid #eee;">
                <strong style="color:#1e3c72; font-size:15px;"><?php echo htmlspecialchars($n['title']); ?></strong>
                <span style="font-size:12px; color:#777; float:right;"><?php echo date('d M Y', strtotime($n['created_at'])); ?></span>
                <p style="font-size:14px; color:#333; margin-top:4px;"><?php echo nl2br(htmlspecialchars($n['message'])); ?></p>
            </div>
        <?php endwhile; ?>
    </div>
    <?php endif; ?>

    <?php echo $message; ?>

    <div class="card-box">
        <h3>Submit Student Marks (<?php echo htmlspecialchars($subject_taught); ?>)</h3>
        <form method="POST" action="">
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
                    <input type="text" name="subject" value="<?php echo htmlspecialchars($subject_taught); ?>" readonly style="background:#eee;">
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
                    <input type="number" name="marks" min="0" max="100" placeholder="e.g., 82" required>
                </div>
            </div>
            <button type="submit" name="submit_marks" class="btn-submit">+ Submit Marks</button>
        </form>
    </div>

    <div class="card-box">
        <h3>Submitted Results - <?php echo htmlspecialchars($subject_taught); ?></h3>
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Reg No</th>
                    <th>Student Name</th>
                    <th>Class</th>
                    <th>Term</th>
                    <th>Marks</th>
                    <th>Grade</th>
                    <th>Remarks</th>
                    <th>Approval Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($exams_result->num_rows > 0): ?>
                    <?php $sn = 1; while ($ex = $exams_result->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo $sn++; ?></td>
                            <td><strong><?php echo htmlspecialchars($ex['reg_number']); ?></strong></td>
                            <td><?php echo htmlspecialchars($ex['full_name']); ?></td>
                            <td><?php echo htmlspecialchars($ex['class_level']); ?></td>
                            <td><?php echo htmlspecialchars($ex['exam_term']); ?></td>
                            <td><?php echo $ex['marks']; ?>%</td>
                            <td><span class="badge grade-<?php echo $ex['grade']; ?>"><?php echo $ex['grade']; ?></span></td>
                            <td><?php echo htmlspecialchars($ex['remarks']); ?></td>
                            <td><strong><?php echo htmlspecialchars($ex['status']); ?></strong></td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan="9" style="text-align:center; color:#777;">No marks submitted for this subject yet.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

</body>
</html>
