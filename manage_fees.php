<?php
session_start();
require 'db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: index.html");
    exit();
}

$message = "";

// 1. RECORD NEW FEE PAYMENT
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['add_fee'])) {
    $student_id = intval($_POST['student_id']);
    $receipt_no = trim($_POST['receipt_no']);
    $academic_year = trim($_POST['academic_year']);
    $total_fee = floatval($_POST['total_fee']);
    $amount_paid = floatval($_POST['amount_paid']);
    $payment_date = $_POST['payment_date'];

    if ($amount_paid < 0 || $total_fee <= 0) {
        $message = "<div class='alert error'>Please enter valid fee amounts!</div>";
    } elseif ($amount_paid > $total_fee) {
        $message = "<div class='alert error'>Amount paid cannot exceed total required fee!</div>";
    } else {
        $balance = $total_fee - $amount_paid;

        $check = $conn->prepare("SELECT id FROM fees WHERE receipt_no = ?");
        $check->bind_param("s", $receipt_no);
        $check->execute();
        $check->store_result();

        if ($check->num_rows > 0) {
            $message = "<div class='alert error'>Receipt number ($receipt_no) has already been used!</div>";
        } else {
            $stmt = $conn->prepare("INSERT INTO fees (student_id, receipt_no, academic_year, total_fee, amount_paid, balance, payment_date) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("issddds", $student_id, $receipt_no, $academic_year, $total_fee, $amount_paid, $balance, $payment_date);

            if ($stmt->execute()) {
                $message = "<div class='alert success'>Fee payment recorded! Remaining Balance: <strong>" . number_format($balance) . " TZS</strong></div>";
            } else {
                $message = "<div class='alert error'>Error: " . $conn->error . "</div>";
            }
            $stmt->close();
        }
        $check->close();
    }
}

// 2. COMPLETE BALANCE (PAY BALANCE)
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['complete_balance'])) {
    $fee_id = intval($_POST['fee_id']);
    $extra_payment = floatval($_POST['extra_payment']);
    $new_date = $_POST['new_payment_date'];

    $f_stmt = $conn->prepare("SELECT total_fee, amount_paid, balance FROM fees WHERE id = ?");
    $f_stmt->bind_param("i", $fee_id);
    $f_stmt->execute();
    $current_fee = $f_stmt->get_result()->fetch_assoc();
    $f_stmt->close();

    if ($current_fee) {
        if ($extra_payment <= 0 || $extra_payment > $current_fee['balance']) {
            $message = "<div class='alert error'>Installment amount must be greater than 0 and not exceed remaining balance (" . number_format($current_fee['balance']) . " TZS)!</div>";
        } else {
            $updated_paid = $current_fee['amount_paid'] + $extra_payment;
            $updated_balance = $current_fee['total_fee'] - $updated_paid;

            $upd_stmt = $conn->prepare("UPDATE fees SET amount_paid = ?, balance = ?, payment_date = ? WHERE id = ?");
            $upd_stmt->bind_param("ddsi", $updated_paid, $updated_balance, $new_date, $fee_id);

            if ($upd_stmt->execute()) {
                $message = "<div class='alert success'>Additional payment received! New Balance: <strong>" . number_format($updated_balance) . " TZS</strong></div>";
            }
            $upd_stmt->close();
        }
    }
}

// 3. DELETE FEE RECORD
if (isset($_GET['delete_id'])) {
    $delete_id = intval($_GET['delete_id']);
    $del_stmt = $conn->prepare("DELETE FROM fees WHERE id = ?");
    $del_stmt->bind_param("i", $delete_id);
    if ($del_stmt->execute()) {
        $message = "<div class='alert success'>Fee payment record deleted successfully!</div>";
    }
    $del_stmt->close();
}

$edit_fee = null;
if (isset($_GET['pay_balance_id'])) {
    $pay_id = intval($_GET['pay_balance_id']);
    $e_stmt = $conn->prepare("SELECT fees.*, students.full_name, students.reg_number FROM fees JOIN students ON fees.student_id = students.id WHERE fees.id = ?");
    $e_stmt->bind_param("i", $pay_id);
    $e_stmt->execute();
    $edit_fee = $e_stmt->get_result()->fetch_assoc();
    $e_stmt->close();
}

$students_list = $conn->query("SELECT id, reg_number, full_name, class_level FROM students ORDER BY full_name ASC");

$search = "";
if (isset($_GET['search']) && !empty(trim($_GET['search']))) {
    $search = trim($_GET['search']);
    $search_param = "%$search%";
    $sql = $conn->prepare("SELECT fees.*, students.reg_number, students.full_name, students.class_level 
                           FROM fees JOIN students ON fees.student_id = students.id 
                           WHERE students.full_name LIKE ? OR students.reg_number LIKE ? OR fees.receipt_no LIKE ? 
                           ORDER BY fees.id DESC");
    $sql->bind_param("sss", $search_param, $search_param, $search_param);
    $sql->execute();
    $fees_result = $sql->get_result();
} else {
    $fees_result = $conn->query("SELECT fees.*, students.reg_number, students.full_name, students.class_level 
                                 FROM fees JOIN students ON fees.student_id = students.id 
                                 ORDER BY fees.id DESC");
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fee Management | Secondary School SMS</title>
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
        .badge { padding: 4px 10px; border-radius: 12px; font-weight: bold; font-size: 12px; color: white; }
        .status-paid { background: #28a745; }
        .status-partial { background: #ffc107; color: #333; }
        .btn-pay-bal { background: #007bff; color: white; padding: 5px 10px; text-decoration: none; border-radius: 4px; font-size: 12px; font-weight: bold; display: inline-block; margin-right: 4px; }
        .btn-delete { background: #dc3545; color: white; padding: 5px 10px; text-decoration: none; border-radius: 4px; font-size: 12px; display: inline-block; }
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
                <li><a href="manage_exams.php">Exams & Results</a></li>
                <li><a href="manage_fees.php" class="active">Fee Payments</a></li>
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
            <h3>School Fees Management</h3>
            <span>Admin: <strong><?php echo htmlspecialchars($_SESSION['full_name']); ?></strong></span>
        </div>

        <?php echo $message; ?>

        <?php if ($edit_fee): ?>
            <div class="card-box" style="border: 2px solid #007bff;">
                <h3 style="color:#007bff;">Complete Balance for: <?php echo htmlspecialchars($edit_fee['full_name'] . " (" . $edit_fee['reg_number'] . ")"); ?></h3>
                <form method="POST" action="manage_fees.php">
                    <input type="hidden" name="fee_id" value="<?php echo $edit_fee['id']; ?>">
                    <div class="form-grid">
                        <div class="form-group">
                            <label>Receipt No</label>
                            <input type="text" value="<?php echo htmlspecialchars($edit_fee['receipt_no']); ?>" readonly style="background:#eee;">
                        </div>
                        <div class="form-group">
                            <label>Remaining Balance (TZS)</label>
                            <input type="text" value="<?php echo number_format($edit_fee['balance']); ?> TZS" readonly style="background:#eee; color:#dc3545; font-weight:bold;">
                        </div>
                        <div class="form-group">
                            <label>Amount Paying Now (TZS)</label>
                            <input type="number" name="extra_payment" max="<?php echo $edit_fee['balance']; ?>" value="<?php echo $edit_fee['balance']; ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Payment Date</label>
                            <input type="date" name="new_payment_date" value="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                    </div>
                    <button type="submit" name="complete_balance" class="btn-submit" style="background:#007bff;">Confirm Payment</button>
                    <a href="manage_fees.php" style="margin-left:15px; color:#dc3545; font-size:14px;">Cancel</a>
                </form>
            </div>
        <?php endif; ?>

        <div class="card-box">
            <h3>Record New Fee Payment</h3>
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
                        <label>Receipt Number</label>
                        <input type="text" name="receipt_no" placeholder="e.g., REC/2026/001" required>
                    </div>
                    <div class="form-group">
                        <label>Academic Year</label>
                        <select name="academic_year" required>
                            <option value="2026">2026</option>
                            <option value="2027">2027</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Total Required Fee (TZS)</label>
                        <input type="number" name="total_fee" placeholder="e.g., 500000" required>
                    </div>
                    <div class="form-group">
                        <label>Amount Paid (TZS)</label>
                        <input type="number" name="amount_paid" placeholder="e.g., 300000" required>
                    </div>
                    <div class="form-group">
                        <label>Payment Date</label>
                        <input type="date" name="payment_date" value="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                </div>
                <button type="submit" name="add_fee" class="btn-submit">+ Save Payment</button>
            </form>
        </div>

        <div class="card-box">
            <div class="table-header">
                <h3>Fee Payment History</h3>
                <form method="GET" action="" class="search-box">
                    <input type="text" name="search" placeholder="Search name, reg no, or receipt..." value="<?php echo htmlspecialchars($search); ?>">
                    <button type="submit">Search</button>
                    <?php if($search !== ""): ?>
                        <a href="manage_fees.php" style="margin-left:5px; font-size:13px; color:#dc3545;">Clear</a>
                    <?php endif; ?>
                </form>
            </div>

            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Receipt No</th>
                        <th>Student Name</th>
                        <th>Class</th>
                        <th>Total Fee</th>
                        <th>Paid (TZS)</th>
                        <th>Balance</th>
                        <th>Status</th>
                        <th>Date</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($fees_result->num_rows > 0): ?>
                        <?php $sn = 1; while ($row = $fees_result->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo $sn++; ?></td>
                                <td><strong><?php echo htmlspecialchars($row['receipt_no']); ?></strong></td>
                                <td><?php echo htmlspecialchars($row['full_name'] . " (" . $row['reg_number'] . ")"); ?></td>
                                <td><?php echo htmlspecialchars($row['class_level']); ?></td>
                                <td><?php echo number_format($row['total_fee']); ?></td>
                                <td style="color:#28a745; font-weight:bold;"><?php echo number_format($row['amount_paid']); ?></td>
                                <td style="color:#dc3545; font-weight:bold;"><?php echo number_format($row['balance']); ?></td>
                                <td>
                                    <?php if ($row['balance'] == 0): ?>
                                        <span class="badge status-paid">Paid</span>
                                    <?php else: ?>
                                        <span class="badge status-partial">Partial</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo htmlspecialchars($row['payment_date']); ?></td>
                                <td>
                                    <?php if ($row['balance'] > 0): ?>
                                        <a href="manage_fees.php?pay_balance_id=<?php echo $row['id']; ?>" class="btn-pay-bal">+ Pay Balance</a>
                                    <?php endif; ?>
                                    <a href="manage_fees.php?delete_id=<?php echo $row['id']; ?>" class="btn-delete" onclick="return confirm('Delete this payment record?');">Delete</a>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr><td colspan="10" style="text-align:center; color:#777;">No fee payments recorded yet.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</body>
</html>
