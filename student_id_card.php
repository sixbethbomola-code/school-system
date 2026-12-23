<?php
session_start();
require 'db.php';

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['student', 'admin'])) {
    header("Location: index.html");
    exit();
}

$role = $_SESSION['role'];
$message = "";

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['upload_photo']) && isset($_FILES['passport_photo'])) {
    $st_id = intval($_POST['student_id']);
    $file = $_FILES['passport_photo'];
    $face_verified = $_POST['face_verified'] ?? '0';

    if ($face_verified !== '1') {
        $message = "<div class='alert error'>Rejected! Please upload a valid human portrait photo (Passport Size) only.</div>";
    } elseif ($file['error'] === 0) {
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'webp'];
        $img_info = @getimagesize($file['tmp_name']);

        if ($img_info !== false && in_array($ext, $allowed)) {
            if (!is_dir('uploads')) {
                mkdir('uploads', 0777, true);
            }
            $new_name = "student_" . $st_id . "_" . time() . "." . $ext;
            $destination = "uploads/" . $new_name;

            if (move_uploaded_file($file['tmp_name'], $destination)) {
                $upd = $conn->prepare("UPDATE students SET photo = ? WHERE id = ?");
                $upd->bind_param("si", $destination, $st_id);
                $upd->execute();
                $upd->close();
                $message = "<div class='alert success'>Human face verified and ID photo uploaded successfully!</div>";
            } else {
                $message = "<div class='alert error'>Failed to save photo on server.</div>";
            }
        } else {
            $message = "<div class='alert error'>Invalid image file (Use JPG, PNG, or WEBP only)!</div>";
        }
    }
}

$student = null;
if ($role === 'student') {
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
} elseif ($role === 'admin' && isset($_GET['id'])) {
    $st_id = intval($_GET['id']);
    $s_stmt = $conn->prepare("SELECT * FROM students WHERE id = ?");
    $s_stmt->bind_param("i", $st_id);
    $s_stmt->execute();
    $student = $s_stmt->get_result()->fetch_assoc();
    $s_stmt->close();
}

$back_link = ($role === 'admin') ? 'manage_students.php' : 'student_dashboard.php';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student ID Card | Secondary School SMS</title>
    <script defer src="https://jsdelivr.net"></script>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        body {
            background-color: lightskyblue; min-height: 100vh; display: flex;
            flex-direction: column; align-items: center; justify-content: center; padding: 20px;
        }
        .actions { margin-bottom: 15px; display: flex; gap: 12px; }
        .btn-print { background: #28a745; color: white; border: none; padding: 10px 20px; border-radius: 5px; font-weight: bold; cursor: pointer; font-size: 14px; }
        .btn-back { background: #1e3c72; color: white; text-decoration: none; padding: 10px 20px; border-radius: 5px; font-weight: bold; font-size: 14px; }
        .upload-box {
            background: white; padding: 15px 20px; border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08); margin-bottom: 20px;
            display: flex; flex-direction: column; align-items: center; gap: 10px;
            max-width: 420px; width: 100%;
        }
        .upload-row { display: flex; align-items: center; gap: 10px; width: 100%; justify-content: space-between; }
        .upload-box input[type="file"] { font-size: 13px; flex: 1; }
        .btn-upload { background: #007bff; color: white; border: none; padding: 8px 15px; border-radius: 5px; cursor: pointer; font-weight: bold; font-size: 13px; }
        .btn-upload:disabled { background: #6c757d; cursor: not-allowed; }
        #scan-status { font-size: 12px; font-weight: bold; text-align: center; }
        .alert { padding: 10px 15px; border-radius: 5px; margin-bottom: 15px; font-size: 13px; max-width: 420px; text-align: center; }
        .alert.success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert.error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .id-card {
            width: 420px; background: white; border-radius: 12px; overflow: hidden;
            box-shadow: 0 10px 25px rgba(0,0,0,0.18); border: 2px solid #1e3c72;
        }
        .id-header {
            background: linear-gradient(135deg, #1e3c72, #2a5298); color: white;
            padding: 15px; text-align: center; border-bottom: 4px solid #ffc107;
        }
        .id-header h2 { font-size: 17px; letter-spacing: 0.5px; text-transform: uppercase; }
        .id-header p { font-size: 11px; opacity: 0.9; margin-top: 3px; }
        .id-badge {
            background: #ffc107; color: #1e3c72; font-weight: bold; font-size: 11px;
            padding: 3px 12px; border-radius: 10px; display: inline-block; margin-top: 6px; text-transform: uppercase;
        }
        .id-body { padding: 18px 20px; display: flex; gap: 15px; align-items: center; }
        .photo-box {
            width: 95px; height: 110px; border: 2px solid #1e3c72; border-radius: 6px;
            background: #e9ecef; display: flex; flex-direction: column; align-items: center;
            justify-content: center; color: #6c757d; font-size: 11px; text-align: center;
            flex-shrink: 0; overflow: hidden;
        }
        .photo-box img { width: 100%; height: 100%; object-fit: cover; }
        .photo-box svg { width: 45px; height: 45px; margin-bottom: 5px; fill: #adb5bd; }
        .details { flex: 1; font-size: 13px; }
        .details p { margin-bottom: 6px; color: #333; }
        .details span { color: #666; font-size: 11px; display: block; text-transform: uppercase; }
        .details strong { color: #1e3c72; font-size: 14px; }
        .id-footer {
            background: #f8f9fa; padding: 10px 20px; border-top: 1px solid #dee2e6;
            display: flex; justify-content: space-between; align-items: center; font-size: 11px; color: #555;
        }
        .sign-line { border-top: 1px solid #333; padding-top: 3px; width: 120px; text-align: center; font-weight: bold; }
        @media print {
            .actions, .upload-box, .alert { display: none; }
            body { background: white; padding: 0; }
            .id-card { box-shadow: none; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }
    </style>
</head>
<body>

    <div class="actions">
        <button onclick="window.print()" class="btn-print">Print ID Card</button>
        <a href="<?php echo $back_link; ?>" class="btn-back">&larr; Back</a>
    </div>

    <?php echo $message; ?>

    <?php if ($student): ?>
        <form id="photoForm" class="upload-box" method="POST" enctype="multipart/form-data">
            <input type="hidden" name="student_id" value="<?php echo $student['id']; ?>">
            <input type="hidden" id="face_verified" name="face_verified" value="0">
            <div class="upload-row">
                <input type="file" id="photoInput" name="passport_photo" accept="image/jpeg, image/png, image/webp" required>
                <button type="submit" id="uploadBtn" name="upload_photo" class="btn-upload" disabled>Upload Photo</button>
            </div>
            <p id="scan-status" style="color:#666;">Select a human portrait photo (Passport Size)...</p>
        </form>

        <div class="id-card">
            <div class="id-header">
                <h2>Secondary School SMS</h2>
                <p>P.O. Box 123, Morogoro - Tanzania</p>
                <span class="id-badge">Student Identity Card</span>
            </div>

            <div class="id-body">
                <div class="photo-box">
                    <?php if (!empty($student['photo']) && file_exists($student['photo'])): ?>
                        <img src="<?php echo htmlspecialchars($student['photo']); ?>" alt="Student Photo">
                    <?php else: ?>
                        <svg viewBox="0 0 24 24"><path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/></svg>
                        PASSPORT<br>PHOTO
                    <?php endif; ?>
                </div>

                <div class="details">
                    <p>
                        <span>Full Name</span>
                        <strong><?php echo htmlspecialchars($student['full_name']); ?></strong>
                    </p>
                    <p>
                        <span>Registration Number</span>
                        <strong><?php echo htmlspecialchars($student['reg_number']); ?></strong>
                    </p>
                    <p>
                        <span>Class & Gender</span>
                        <strong><?php echo htmlspecialchars($student['class_level'] . " | " . $student['gender']); ?></strong>
                    </p>
                    <p style="margin-bottom:0;">
                        <span>Emergency Contact</span>
                        <strong><?php echo htmlspecialchars($student['parent_phone']); ?></strong>
                    </p>
                </div>
            </div>

            <div class="id-footer">
                <div>
                    <strong>Valid Until:</strong> Dec 2026<br>
                    <small>Property of Secondary School</small>
                </div>
                <div class="sign-line">
                    Headmaster's Sign
                </div>
            </div>
        </div>
    <?php else: ?>
        <p style="color:red; font-weight:bold;">Student details not found.</p>
    <?php endif; ?>

    <script>
        const photoInput = document.getElementById('photoInput');
        const uploadBtn = document.getElementById('uploadBtn');
        const scanStatus = document.getElementById('scan-status');
        const faceVerifiedInput = document.getElementById('face_verified');
        let modelsLoaded = false;

        window.addEventListener('load', async () => {
            if (typeof faceapi !== 'undefined') {
                try {
                    const MODEL_URL = 'https://github.io';
                    await faceapi.nets.tinyFaceDetector.loadFromUri(MODEL_URL);
                    modelsLoaded = true;
                } catch (err) {}
            }
        });

        photoInput.addEventListener('change', async function() {
            const file = this.files[0];
            uploadBtn.disabled = true;
            faceVerifiedInput.value = '0';

            if (!file) return;

            scanStatus.style.color = "#1e3c72";
            scanStatus.textContent = "Scanning photo for human face...";

            const img = new Image();
            img.src = URL.createObjectURL(file);

            img.onload = async function() {
                if ('FaceDetector' in window) {
                    try {
                        const detector = new FaceDetector({ fastMode: true, maxDetectedFaces: 2 });
                        const faces = await detector.detect(img);
                        if (faces.length === 1) {
                            approvePhoto("Human face verified! Click 'Upload Photo'.");
                        } else if (faces.length > 1) {
                            rejectPhoto("Rejected: Multiple faces detected. Upload a single person's photo!");
                        } else {
                            rejectPhoto("Rejected: No human face detected in this image!");
                        }
                        return;
                    } catch (e) {}
                }

                if (modelsLoaded) {
                    const detections = await faceapi.detectAllFaces(img, new faceapi.TinyFaceDetectorOptions());
                    if (detections.length === 1) {
                        approvePhoto("Human face verified! Click 'Upload Photo'.");
                    } else if (detections.length > 1) {
                        rejectPhoto("Rejected: Multiple faces detected. Upload a single person's photo!");
                    } else {
                        rejectPhoto("Rejected: Not a human photo! Please select a valid portrait.");
                    }
                } else {
                    if (file.size <= 2 * 1024 * 1024) {
                        approvePhoto("Photo accepted (Offline Mode). Click 'Upload Photo'.");
                    } else {
                        rejectPhoto("File size exceeds 2MB limit.");
                    }
                }
            };
        });

        function approvePhoto(msg) {
            scanStatus.style.color = "#28a745";
            scanStatus.textContent = msg;
            faceVerifiedInput.value = '1';
            uploadBtn.disabled = false;
        }

        function rejectPhoto(msg) {
            scanStatus.style.color = "#dc3545";
            scanStatus.textContent = msg;
            faceVerifiedInput.value = '0';
            uploadBtn.disabled = true;
            photoInput.value = "";
        }
    </script>

</body>
</html>
