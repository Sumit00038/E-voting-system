<?php
/**
 * Secure image upload handling.
 * Checks size, extension, real MIME type and image structure. Stores with a random name.
 */
declare(strict_types=1);

/**
 * @return string|null New file name inside uploads/, or null when no file was sent.
 * @throws RuntimeException With a user-safe message when the file is rejected.
 */
function upload_image(string $field): ?string
{
    if (empty($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    $file = $_FILES[$field];
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Upload failed. Please choose a smaller image and try again.');
    }
    if (!is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('Upload failed. Please try again.');
    }
    if ((int) $file['size'] <= 0 || (int) $file['size'] > (int) config('max_upload_bytes')) {
        $maxMb = round(((int) config('max_upload_bytes')) / 1048576, 1);
        throw new RuntimeException("Image is too large. Maximum size is {$maxMb} MB.");
    }

    $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
    $allowed = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif'];
    if (!isset($allowed[$ext])) {
        throw new RuntimeException('Only JPG, PNG and GIF images are allowed.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string) $finfo->file($file['tmp_name']);
    if ($mime !== $allowed[$ext]) {
        throw new RuntimeException('The file is not a valid image.');
    }

    $info = @getimagesize($file['tmp_name']);
    $expected = ['image/jpeg' => IMAGETYPE_JPEG, 'image/png' => IMAGETYPE_PNG, 'image/gif' => IMAGETYPE_GIF];
    if ($info === false || ($info[2] ?? null) !== $expected[$mime]) {
        throw new RuntimeException('The file is not a valid image.');
    }

    $uploadsDir = APP_ROOT . '/uploads';
    if (!is_dir($uploadsDir) && !@mkdir($uploadsDir, 0775, true)) {
        app_log('upload', 'uploads directory is missing and cannot be created');
        throw new RuntimeException('Upload is not available right now.');
    }

    // Normalise extension to the real image type.
    $realExt = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif'][$mime];
    $newName = bin2hex(random_bytes(16)) . '.' . $realExt;
    if (!move_uploaded_file($file['tmp_name'], $uploadsDir . '/' . $newName)) {
        throw new RuntimeException('Could not save the image. Please try again.');
    }
    @chmod($uploadsDir . '/' . $newName, 0644);
    return $newName;
}
