<?php
// Shared POST handling for employee create/edit.
// Expects $pdo. Returns [data(array), errors(array), photoFile(?string)].
function employee_validate_post(PDO $pdo, array $post, $excludeId = 0) {
    $data = [
        'first_name' => trim($post['first_name'] ?? ''),
        'last_name'  => trim($post['last_name'] ?? ''),
        'gender'     => in_array($post['gender'] ?? '', ['Male','Female','Other'], true) ? $post['gender'] : null,
        'date_of_birth' => $post['date_of_birth'] ?: null,
        'national_id'   => trim($post['national_id'] ?? '') ?: null,
        'email'      => strtolower(trim($post['email'] ?? '')),
        'phone'      => trim($post['phone'] ?? '') ?: null,
        'province'   => trim($post['province'] ?? '') ?: null,
        'district'   => trim($post['district'] ?? '') ?: null,
        'sector'     => trim($post['sector'] ?? '') ?: null,
        'cell'       => trim($post['cell'] ?? '') ?: null,
        'village'    => trim($post['village'] ?? '') ?: null,
        'department_id' => (int)($post['department_id'] ?? 0) ?: null,
        'position_id'   => (int)($post['position_id'] ?? 0) ?: null,
        'employment_type'   => in_array($post['employment_type'] ?? '', ['Permanent','Contract','Part-time','Intern','Probation'], true) ? $post['employment_type'] : 'Permanent',
        'employment_status' => in_array($post['employment_status'] ?? '', ['Active','Inactive','On Leave','Suspended'], true) ? $post['employment_status'] : 'Active',
        'hire_date'  => $post['hire_date'] ?: null,
        'basic_salary' => max(0, (float)($post['basic_salary'] ?? 0)),
        'emergency_contact_name'  => trim($post['emergency_contact_name'] ?? '') ?: null,
        'emergency_contact_phone' => trim($post['emergency_contact_phone'] ?? '') ?: null,
        'address'    => trim($post['address'] ?? '') ?: null,
        'notes'      => trim($post['notes'] ?? '') ?: null,
    ];
    $errors = [];
    if ($data['first_name'] === '' || mb_strlen($data['first_name']) > 80) $errors['first_name'] = 'First name is required (max 80 chars).';
    if ($data['last_name'] === '' || mb_strlen($data['last_name']) > 80)  $errors['last_name'] = 'Last name is required (max 80 chars).';
    if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'A valid email address is required.';
    else {
        $s = $pdo->prepare('SELECT id FROM employees WHERE email = ? AND id <> ?');
        $s->execute([$data['email'], $excludeId]);
        if ($s->fetch()) $errors['email'] = 'This email address is already used by another employee.';
    }
    if ($data['phone'] !== null && !preg_match('/^[0-9+\s\-()]{6,40}$/', $data['phone']))
        $errors['phone'] = 'Phone number looks invalid.';
    if ($data['date_of_birth'] && strtotime($data['date_of_birth']) > time())
        $errors['date_of_birth'] = 'Date of birth cannot be in the future.';
    if ($data['hire_date'] && strtotime($data['hire_date']) > time())
        $errors['hire_date'] = 'Hire date cannot be in the future.';
    foreach (['department_id','position_id'] as $fk) {
        if ($data[$fk]) {
            $t = $fk === 'department_id' ? 'departments' : 'positions';
            $s = $pdo->prepare("SELECT COUNT(*) FROM `$t` WHERE id=?");
            $s->execute([$data[$fk]]);
            if (!$s->fetchColumn()) $data[$fk] = null;
        }
    }
    return [$data, $errors];
}

/** Handle optional photo upload. Returns [filename|null, error|null]. */
function employee_handle_photo(array $file) {
    if (empty($file['name']) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return [null, null];
    if ($file['error'] !== UPLOAD_ERR_OK) return [null, 'Upload failed.'];
    if ($file['size'] > 2 * 1024 * 1024) return [null, 'Photo must be under 2 MB.'];
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg','jpeg','png','webp'], true)) return [null, 'Only JPG, PNG or WebP images are allowed.'];
    $info = @getimagesize($file['tmp_name']);
    if (!$info) return [null, 'The uploaded file is not a valid image.'];
    $dir = dirname(__DIR__) . '/uploads/employees';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $name = 'emp_' . bin2hex(random_bytes(8)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) return [null, 'Could not store the photo.'];
    return [$name, null];
}
