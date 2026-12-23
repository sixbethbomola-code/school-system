<?php
session_start();
require 'db.php';

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'academic'])) {
    header("Location: index.html");
    exit();
}

$role = $_SESSION['role'];
$records_result = $conn->query("
    SELECT discipline.*, students.reg_number, students.full_name, students.class_level 
    FROM discipline 
    JOIN students ON discipline.student_id = students.id 
    ORDER BY discipline.record_date DESC, discipline.id DESC
");

$back_link = ($role === 'admin') ? 'admin_dashboard.php' : 'academic_dashboard.php';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Discipline Reports | Secondary School SMS</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        body { background-color: lightskyblue; padding: 20px; }
        .container { max-width: 1100px; margin: 0 auto; }
        .header-bar {
            background: #1e3c72; color: white; padding: 20px 25px; border-radius: 8px;
            display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px;
        }
        .btn-back { background: #17a2b8; color: white; text-decoration: none; padding: 8px 15px; border-radius: 5px; font-weight: bold; font-size: 14px; }
        .card-box { background: white; padding: 25px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); margin-bottom: 25px; }
        .card-box h3 { color: #1e3c72; margin-bottom: 15px; border-bottom: 2px solid #f4f6f9; padding-bottom: 10px; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        table th, table td { padding: 12px; text-align: left; border-bottom: 1px solid #eee; font-size: 13px; }
        table th { background: #1e3c72; color: white; }
        .badge { padding: 4px 10px; border-radius: 12px; font-size: 11px; font-weight: bold; color: white; }
        .type-Positive { background: #28a745; }
        .type-Offense { background: #dc3545; }
    </style>
</head>
<body>

<div class="container">
    <div class="header-bar">
        <div>
            <h2>School Discipline & Conduct Overview</h2>
            <p>View-Only report managed by the Discipline Master's Office</p>
        </div>
        <a href="<?php echo $back_link; ?>" class="btn-back">&larr; Back to Dashboard</a>
    </div>

    <div class="card-box">
        <h3>Student Disciplinary & Conduct Records</h3>
        <table>
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Student</th>
                    <th>Class</th>
                    <th>Type</th>
                    <th>Description</th>
                    <th>Action Taken / Award</th>
                    <th>Recorded By</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($records_result->num_rows > 0): ?>
                    <?php while ($r = $records_result->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($r['record_date']); ?></td>
                            <td><strong><?php echo htmlspecialchars($r['full_name'] . " (" . $r['reg_number'] . ")"); ?></strong></td>
                            <td><?php echo htmlspecialchars($r['class_level']); ?></td>
                            <td>
                                <?php if ($r['record_type'] === 'Positive'): ?>
                                    <span class="badge type-Positive">Good Conduct</span>
                                <?php else: ?>
                                    <span class="badge type-Offense">Offense</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo htmlspecialchars($r['description']); ?></td>
                            <td><?php echo htmlspecialchars($r['action_taken']); ?></td>
                            <td><?php echo htmlspecialchars($r['recorded_by']); ?></td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan="7" style="text-align:center; color:#777;">No disciplinary records found.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

</body>
</html>
