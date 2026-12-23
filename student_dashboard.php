<?php
session_start();
require 'db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header("Location: index.html");
    exit();
}

$user_id = $_SESSION['user_id'];
$u_stmt = $conn->prepare("SELECT username FROM users WHERE id = ?");
$u_stmt->bind_param("i", $user_id);
$u_stmt->execute();
$reg_number = $u_stmt->get_result()->fetch_assoc()['username'];
$u_stmt->close();

$s_stmt = $conn->prepare("SELECT * FROM students WHERE reg_number = ?");
$s_stmt->bind_param("s", $reg_number);
$s_stmt->execute();
$student = $s_stmt->get_result()->fetch_assoc();
$s_stmt->close();

$student_id = $student['id'] ?? 0;
$class_level = $student['class_level'] ?? '';

// CHECK FEE CLEARANCE STATUS
$fee_check_stmt = $conn->prepare("SELECT COUNT(*) as records, SUM(balance) as total_balance FROM fees WHERE student_id = ?");
$fee_check_stmt->bind_param("i", $student_id);
$fee_check_stmt->execute();
$fee_status = $fee_check_stmt->get_result()->fetch_assoc();
$fee_check_stmt->close();

$has_fee_record = ($fee_status['records'] > 0);
$total_balance = floatval($fee_status['total_balance'] ?? 0);
$can_view_results = ($has_fee_record && $total_balance <= 0);

// Fetch Approved Exam Results
$exams_stmt = $conn->prepare("SELECT * FROM exams WHERE student_id = ? AND status = 'Approved' ORDER BY id DESC");
$exams_stmt->bind_param("i", $student_id);
$exams_stmt->execute();
$exams_result = $exams_stmt->get_result();

// Fetch Fee Statement
$fees_stmt = $conn->prepare("SELECT * FROM fees WHERE student_id = ? ORDER BY id DESC");
$fees_stmt->bind_param("i", $student_id);
$fees_stmt->execute();
$fees_result = $fees_stmt->get_result();

// Fetch Class Timetable
$tt_stmt = $conn->prepare("SELECT * FROM timetable WHERE class_level = ? ORDER BY FIELD(day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'), time_slot ASC");
$tt_stmt->bind_param("s", $class_level);
$tt_stmt->execute();
$tt_result = $tt_stmt->get_result();

// Fetch Discipline Records
$disc_stmt = $conn->prepare("SELECT * FROM discipline WHERE student_id = ? ORDER BY record_date DESC");
$disc_stmt->bind_param("i", $student_id);
$disc_stmt->execute();
$disc_result = $disc_stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Portal | Secondary School SMS</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        body { background-color: lightskyblue; padding: 20px; }
        .container { max-width: 1000px; margin: 0 auto; }
        .header-bar {
            background: #1e3c72; color: white; padding: 20px 25px; border-radius: 8px;
            display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; flex-wrap: wrap; gap: 10px;
        }
        .header-actions { display: flex; gap: 8px; flex-wrap: wrap; }
        .btn-print { background: #28a745; color: white; border: none; padding: 8px 15px; border-radius: 5px; cursor: pointer; font-weight: bold; font-size: 14px; }
        .btn-logout { background: #dc3545; color: white; text-decoration: none; padding: 8px 15px; border-radius: 5px; font-weight: bold; font-size: 14px; }
        .card-box { background: white; padding: 25px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); margin-bottom: 25px; }
        .card-box h3 { color: #1e3c72; margin-bottom: 15px; border-bottom: 2px solid #f4f6f9; padding-bottom: 10px; }
        .profile-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; }
        .profile-item { background: #f8f9fa; padding: 12px; border-radius: 5px; border-left: 4px solid #1e3c72; }
        .profile-item span { display: block; font-size: 12px; color: #666; }
        .profile-item strong { font-size: 15px; color: #333; }
        table { width: 100%; border-collapse: collapse; }
        table th, table td { padding: 12px; text-align: left; border-bottom: 1px solid #eee; font-size: 14px; }
        table th { background: #1e3c72; color: white; }
        .badge { padding: 4px 10px; border-radius: 12px; font-weight: bold; font-size: 12px; color: white; }
        .grade-A, .status-paid { background: #28a745; }
        .grade-B { background: #17a2b8; }
        .grade-C { background: #007bff; }
        .grade-D, .status-partial { background: #ffc107; color: #333; }
        .grade-F { background: #dc3545; }
        .comment-box {
            margin-top: 20px; padding: 15px; background: #e9f5ff;
            border-left: 5px solid #007bff; border-radius: 5px; font-size: 14px; color: #1e3c72;
        }
        .locked-box {
            background: #fff3cd; border: 1px solid #ffeeba; color: #856404;
            padding: 25px; border-radius: 8px; text-align: center;
        }
        .locked-box h4 { font-size: 18px; margin-bottom: 8px; color: #dc3545; }
        @media print {
            .header-actions { display: none; }
            body { background: white; padding: 0; }
            .card-box { box-shadow: none; border: 1px solid #ddd; }
        }
    </style>
</head>
<body>

<div class="container">
    <div class="header-bar">
        <div>
            <h2>Student Portal - Secondary School SMS</h2>
            <p>Welcome, <strong><?php echo htmlspecialchars($_SESSION['full_name']); ?></strong></p>
        </div>
        <div class="header-actions">
            <?php if ($can_view_results): ?>
                <button onclick="window.print()" class="btn-print">Print Report</button>
            <?php endif; ?>
            <a href="student_id_card.php" style="background:#17a2b8; color:white; text-decoration:none; padding:8px 15px; border-radius:5px; font-weight:bold; font-size:14px;">ID Card</a>
            <a href="change_password.php" style="background:#ffc107; color:#333; text-decoration:none; padding:8px 15px; border-radius:5px; font-weight:bold; font-size:14px;">Change Password</a>
            <a href="logout.php" class="btn-logout">Logout</a>
        </div>
    </div>

    <!-- School Notice Board -->
    <?php
    $n_query = $conn->query("SELECT * FROM notices WHERE target_audience IN ('All', 'Students') ORDER BY id DESC LIMIT 3");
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

    <!-- Student Profile -->
    <div class="card-box">
        <h3>Student Profile</h3>
        <?php if ($student): ?>
            <div class="profile-grid">
                <div class="profile-item">
                    <span>Full Name</span>
                    <strong><?php echo htmlspecialchars($student['full_name']); ?></strong>
                </div>
                <div class="profile-item">
                    <span>Registration Number</span>
                    <strong><?php echo htmlspecialchars($student['reg_number']); ?></strong>
                </div>
                <div class="profile-item">
                    <span>Class Level</span>
                    <strong><?php echo htmlspecialchars($student['class_level']); ?></strong>
                </div>
                <div class="profile-item">
                    <span>Gender & Parent Contact</span>
                    <strong><?php echo htmlspecialchars($student['gender'] . " | " . $student['parent_phone']); ?></strong>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Academic Results -->
    <div class="card-box">
        <h3>Academic Examination Results</h3>
        <?php if ($can_view_results): ?>
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Subject</th>
                        <th>Exam Term</th>
                        <th>Marks</th>
                        <th>Grade</th>
                        <th>Remarks</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($exams_result->num_rows > 0): ?>
                        <?php $sn = 1; while ($ex = $exams_result->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo $sn++; ?></td>
                                <td><strong><?php echo htmlspecialchars($ex['subject']); ?></strong></td>
                                <td><?php echo htmlspecialchars($ex['exam_term']); ?></td>
                                <td><?php echo $ex['marks']; ?>%</td>
                                <td><span class="badge grade-<?php echo $ex['grade']; ?>"><?php echo $ex['grade']; ?></span></td>
                                <td><?php echo htmlspecialchars($ex['remarks']); ?></td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" style="text-align:center; color:#777;">No approved examination results available yet.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>

            <?php if (!empty($student['academic_comment'])): ?>
                <div class="comment-box">
                    <strong>Academic Master's Remarks:</strong><br>
                    "<?php echo htmlspecialchars($student['academic_comment']); ?>"
                </div>
            <?php endif; ?>
        <?php else: ?>
            <div class="locked-box">
                <h4>Results Blocked (Fee Balance Pending)</h4>
                <?php if (!$has_fee_record): ?>
                    <p>No fee payment record found in the system. Please complete your school fees payment with the Bursar to unlock your results.</p>
                <?php else: ?>
                    <p>You have an outstanding fee balance of <strong><?php echo number_format($total_balance); ?> TZS</strong>. Please clear your balance with the Bursar to view your results.</p>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Class Timetable -->
    <div class="card-box">
        <h3>Class Timetable (<?php echo htmlspecialchars($class_level); ?>)</h3>
        <table>
            <thead>
                <tr>
                    <th>Day</th>
                    <th>Time Slot</th>
                    <th>Subject</th>
                    <th>Teacher</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($tt_result->num_rows > 0): ?>
                    <?php while ($tt = $tt_result->fetch_assoc()): ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($tt['day_of_week']); ?></strong></td>
                            <td><?php echo htmlspecialchars($tt['time_slot']); ?></td>
                            <td><?php echo htmlspecialchars($tt['subject']); ?></td>
                            <td><?php echo htmlspecialchars($tt['teacher_name']); ?></td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan="4" style="text-align:center; color:#777;">Timetable for your class has not been published yet.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Fee Payment Statement -->
    <div class="card-box">
        <h3>School Fee Payment Statement</h3>
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Receipt No</th>
                    <th>Academic Year</th>
                    <th>Total Fee (TZS)</th>
                    <th>Amount Paid (TZS)</th>
                    <th>Balance</th>
                    <th>Status</th>
                    <th>Date</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($fees_result->num_rows > 0): ?>
                    <?php $sn = 1; while ($fee = $fees_result->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo $sn++; ?></td>
                            <td><strong><?php echo htmlspecialchars($fee['receipt_no']); ?></strong></td>
                            <td><?php echo htmlspecialchars($fee['academic_year']); ?></td>
                            <td><?php echo number_format($fee['total_fee']); ?></td>
                            <td style="color:#28a745; font-weight:bold;"><?php echo number_format($fee['amount_paid']); ?></td>
                            <td style="color:#dc3545; font-weight:bold;"><?php echo number_format($fee['balance']); ?></td>
                            <td>
                                <?php if ($fee['balance'] == 0): ?>
                                    <span class="badge status-paid">Paid</span>
                                <?php else: ?>
                                    <span class="badge status-partial">Partial</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo htmlspecialchars($fee['payment_date']); ?></td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="8" style="text-align:center; color:#777;">No fee payment records found.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Discipline & Conduct Records -->
    <div class="card-box">
        <h3>Discipline & Conduct Records</h3>
        <table>
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Type</th>
                    <th>Description</th>
                    <th>Action / Award</th>
                    <th>Recorded By</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($disc_result->num_rows > 0): ?>
                    <?php while ($d = $disc_result->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($d['record_date']); ?></td>
                            <td>
                                <?php if ($d['record_type'] === 'Positive'): ?>
                                    <span class="badge status-paid">Good Conduct</span>
                                <?php else: ?>
                                    <span class="badge grade-F">Offense</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo htmlspecialchars($d['description']); ?></td>
                            <td><?php echo htmlspecialchars($d['action_taken']); ?></td>
                            <td><?php echo htmlspecialchars($d['recorded_by']); ?></td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan="5" style="text-align:center; color:#777;">No disciplinary offenses recorded (Good Conduct).</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

</body>
</html>
