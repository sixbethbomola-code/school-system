<?php
session_start();
require 'db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: index.html");
    exit();
}

$total_users = intval($conn->query("SELECT COUNT(*) AS c FROM users")->fetch_assoc()['c']);
$total_students = intval($conn->query("SELECT COUNT(*) AS c FROM students")->fetch_assoc()['c']);
$total_teachers = intval($conn->query("SELECT COUNT(*) AS c FROM teachers")->fetch_assoc()['c']);

$fee_data = $conn->query("SELECT SUM(amount_paid) AS paid, SUM(balance) AS bal FROM fees")->fetch_assoc();
$total_fees = floatval($fee_data['paid'] ?? 0);
$total_balance = floatval($fee_data['bal'] ?? 0);
$grand_fee_total = ($total_fees + $total_balance) > 0 ? ($total_fees + $total_balance) : 1;

$paid_pct = round(($total_fees / $grand_fee_total) * 100);

$male_count = intval($conn->query("SELECT COUNT(*) AS c FROM students WHERE gender = 'Male'")->fetch_assoc()['c']);
$female_count = intval($conn->query("SELECT COUNT(*) AS c FROM students WHERE gender = 'Female'")->fetch_assoc()['c']);
$gender_total = ($male_count + $female_count) > 0 ? ($male_count + $female_count) : 1;

$male_pct = round(($male_count / $gender_total) * 100);
$female_pct = round(($female_count / $gender_total) * 100);

$classes = ['Form 1', 'Form 2', 'Form 3', 'Form 4', 'Form 5', 'Form 6'];
$class_counts = [];
$max_class = 1;
foreach ($classes as $cls) {
    $c_stmt = $conn->prepare("SELECT COUNT(*) AS c FROM students WHERE class_level = ?");
    $c_stmt->bind_param("s", $cls);
    $c_stmt->execute();
    $cnt = intval($c_stmt->get_result()->fetch_assoc()['c']);
    $class_counts[$cls] = $cnt;
    if ($cnt > $max_class) $max_class = $cnt;
    $c_stmt->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | Secondary School SMS</title>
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
        .cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 20px; margin-bottom: 30px; }
        .card { background: white; padding: 22px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.08); border-left: 5px solid #1e3c72; }
        .card h3 { color: #666; font-size: 13px; margin-bottom: 8px; }
        .card p { font-size: 24px; font-weight: bold; color: #1e3c72; }
        .charts-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(310px, 1fr)); gap: 20px; }
        .chart-box { background: white; padding: 22px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.08); }
        .chart-box h3 { color: #1e3c72; font-size: 15px; margin-bottom: 18px; border-bottom: 2px solid #f4f6f9; padding-bottom: 10px; }
        .circle-chart { width: 150px; height: 150px; border-radius: 50%; margin: 10px auto 20px; display: flex; align-items: center; justify-content: center; }
        .legend { font-size: 13px; }
        .legend-item { display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; padding: 6px 10px; background: #f8f9fa; border-radius: 5px; }
        .dot { width: 12px; height: 12px; border-radius: 3px; display: inline-block; margin-right: 8px; }
        .bar-row { margin-bottom: 12px; }
        .bar-label { display: flex; justify-content: space-between; font-size: 13px; font-weight: 600; margin-bottom: 4px; color: #333; }
        .bar-bg { width: 100%; height: 14px; background: #e9ecef; border-radius: 7px; overflow: hidden; }
        .bar-fill { height: 100%; background: linear-gradient(90deg, #1e3c72, #2a5298); border-radius: 7px; transition: width 0.5s; }
    </style>
</head>
<body>

    <div class="sidebar">
        <div>
            <h2>School SMS</h2>
            <ul>
                <li><a href="admin_dashboard.php" class="active">Dashboard</a></li>
                <li><a href="manage_students.php">Students</a></li>
                <li><a href="manage_teachers.php">Teachers</a></li>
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
            <h3>Welcome, Headmaster (Admin)!</h3>
            <span>Role: <strong>Administrator</strong></span>
        </div>

        <div class="cards">
            <div class="card">
                <h3>System Users</h3>
                <p><?php echo $total_users; ?></p>
            </div>
            <div class="card" style="border-left-color: #28a745;">
                <h3>Total Students</h3>
                <p><?php echo $total_students; ?></p>
            </div>
            <div class="card" style="border-left-color: #ffc107;">
                <h3>Total Teachers</h3>
                <p><?php echo $total_teachers; ?></p>
            </div>
            <div class="card" style="border-left-color: #17a2b8;">
                <h3>Total Fees Collected</h3>
                <p><?php echo number_format($total_fees); ?> TZS</p>
            </div>
        </div>

        <div class="charts-grid">
            <div class="chart-box">
                <h3>Students by Gender (Male vs Female)</h3>
                <div class="circle-chart" style="background: conic-gradient(#1e3c72 0% <?php echo $male_pct; ?>%, #e83e8c <?php echo $male_pct; ?>% 100%);"></div>
                <div class="legend">
                    <div class="legend-item">
                        <span><i class="dot" style="background:#1e3c72;"></i>Male Students</span>
                        <strong><?php echo $male_count; ?> (<?php echo $male_pct; ?>%)</strong>
                    </div>
                    <div class="legend-item">
                        <span><i class="dot" style="background:#e83e8c;"></i>Female Students</span>
                        <strong><?php echo $female_count; ?> (<?php echo $female_pct; ?>%)</strong>
                    </div>
                </div>
            </div>

            <div class="chart-box">
                <h3>Student Enrollment by Class</h3>
                <?php foreach ($class_counts as $cls => $cnt): 
                    $bar_w = round(($cnt / $max_class) * 100);
                ?>
                    <div class="bar-row">
                        <div class="bar-label">
                            <span><?php echo $cls; ?></span>
                            <span><?php echo $cnt; ?> Students</span>
                        </div>
                        <div class="bar-bg">
                            <div class="bar-fill" style="width: <?php echo $bar_w; ?>%;"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="chart-box">
                <h3>Fee Collection Summary (TZS)</h3>
                <div class="circle-chart" style="background: conic-gradient(#28a745 0% <?php echo $paid_pct; ?>%, #dc3545 <?php echo $paid_pct; ?>% 100%);">
                    <div style="width:85px; height:85px; background:white; border-radius:50%; display:flex; align-items:center; justify-content:center; font-weight:bold; font-size:14px; color:#1e3c72;">
                        <?php echo $paid_pct; ?>% Paid
                    </div>
                </div>
                <div class="legend">
                    <div class="legend-item">
                        <span><i class="dot" style="background:#28a745;"></i>Fees Collected</span>
                        <strong style="color:#28a745;"><?php echo number_format($total_fees); ?> TZS</strong>
                    </div>
                    <div class="legend-item">
                        <span><i class="dot" style="background:#dc3545;"></i>Pending Balance</span>
                        <strong style="color:#dc3545;"><?php echo number_format($total_balance); ?> TZS</strong>
                    </div>
                </div>
            </div>
        </div>
    </div>

</body>
</html>
