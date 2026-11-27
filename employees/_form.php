<?php
// Shared employee form. Expects: $f (field values), $departments, $positions, $errors, $empId, $photoUrl
$v = function ($k) use ($f) { return $f[$k] ?? ''; };
$err = function ($k) use ($errors) { return !empty($errors[$k]) ? '<div class="hint" style="color:var(--danger)">' . e($errors[$k]) . '</div>' : ''; };
$provinces = ['Kigali City','Northern Province','Southern Province','Eastern Province','Western Province'];
$districts = ['Gasabo','Kicukiro','Nyarugenge','Musanze','Burera','Gakenke','Rulindo','Huye','Nyanza','Muhanga','Rwamagana','Kayonza','Ngoma','Kirehe','Rubavu','Rusizi','Nyamasheke','Karongi'];
?>
<form method="post" enctype="multipart/form-data" id="empForm">
  <div class="section-title">Personal information</div>
  <div class="form-row-3">
    <div class="field"><label class="f_label">First name <span class="req">*</span></label>
      <input class="form-control" name="first_name" value="<?= e($v('first_name')) ?>" required><?= $err('first_name') ?></div>
    <div class="field"><label class="f_label">Last name <span class="req">*</span></label>
      <input class="form-control" name="last_name" value="<?= e($v('last_name')) ?>" required><?= $err('last_name') ?></div>
    <div class="field"><label class="f_label">Gender</label>
      <select class="form-select" name="gender">
        <option value="">—</option>
        <?php foreach (['Male','Female','Other'] as $g): ?>
          <option <?= $v('gender') === $g ? 'selected' : '' ?>><?= $g ?></option>
        <?php endforeach; ?>
      </select></div>
  </div>
  <div class="form-row-3">
    <div class="field"><label class="f_label">Date of birth</label>
      <input class="form-control" type="date" name="date_of_birth" value="<?= e($v('date_of_birth')) ?>"></div>
    <div class="field"><label class="f_label">National ID <span class="text-muted" style="font-weight:400">(optional)</span></label>
      <input class="form-control" name="national_id" value="<?= e($v('national_id')) ?>" maxlength="60"></div>
    <div class="field"><label class="f_label">Phone</label>
      <input class="form-control" name="phone" value="<?= e($v('phone')) ?>" placeholder="07XXXXXXXX"></div>
  </div>
  <div class="form-row">
    <div class="field"><label class="f_label">Email <span class="req">*</span></label>
      <input class="form-control" type="email" name="email" value="<?= e($v('email')) ?>" required><?= $err('email') ?></div>
    <div class="field"><label class="f_label">Profile photo</label>
      <input class="form-control" type="file" name="photo" accept="image/jpeg,image/png,image/webp">
      <div class="hint">JPG, PNG or WebP, max 2 MB. <?= !empty($photoUrl) ? 'Current photo kept if unchanged.' : '' ?></div><?= $err('photo') ?></div>
  </div>

  <div class="section-title">Location</div>
  <div class="form-row-3">
    <div class="field"><label class="f_label">Province</label>
      <input class="form-control" name="province" list="provinceList" value="<?= e($v('province')) ?>"><datalist id="provinceList"><?php foreach ($provinces as $p): ?><option value="<?= e($p) ?>"><?php endforeach; ?></datalist></div>
    <div class="field"><label class="f_label">District</label>
      <input class="form-control" name="district" list="districtList" value="<?= e($v('district')) ?>"><datalist id="districtList"><?php foreach ($districts as $d): ?><option value="<?= e($d) ?>"><?php endforeach; ?></datalist></div>
    <div class="field"><label class="f_label">Sector</label>
      <input class="form-control" name="sector" value="<?= e($v('sector')) ?>"></div>
  </div>
  <div class="form-row-3">
    <div class="field"><label class="f_label">Cell</label>
      <input class="form-control" name="cell" value="<?= e($v('cell')) ?>"></div>
    <div class="field"><label class="f_label">Village</label>
      <input class="form-control" name="village" value="<?= e($v('village')) ?>"></div>
    <div class="field"><label class="f_label">Address</label>
      <input class="form-control" name="address" value="<?= e($v('address')) ?>" placeholder="Street / landmark"></div>
  </div>

  <div class="section-title">Employment</div>
  <div class="form-row-3">
    <div class="field"><label class="f_label">Department</label>
      <select class="form-select" name="department_id" id="departmentSelect">
        <option value="">—</option>
        <?php foreach ($departments as $d): ?>
          <option value="<?= $d['id'] ?>" <?= (int)$v('department_id') === (int)$d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option>
        <?php endforeach; ?>
      </select></div>
    <div class="field"><label class="f_label">Position</label>
      <select class="form-select" name="position_id" id="positionSelect">
        <option value="">—</option>
        <?php foreach ($positions as $p): ?>
          <option value="<?= $p['id'] ?>" data-dept="<?= (int)$p['department_id'] ?>"
            <?= (int)$v('position_id') === (int)$p['id'] ? 'selected' : '' ?>><?= e($p['title']) ?></option>
        <?php endforeach; ?>
      </select></div>
    <div class="field"><label class="f_label">Employment type</label>
      <select class="form-select" name="employment_type">
        <?php foreach (['Permanent','Contract','Part-time','Intern','Probation'] as $t): ?>
          <option <?= $v('employment_type') === $t ? 'selected' : '' ?>><?= $t ?></option>
        <?php endforeach; ?>
      </select></div>
  </div>
  <div class="form-row-3">
    <div class="field"><label class="f_label">Status</label>
      <select class="form-select" name="employment_status">
        <?php foreach (['Active','Inactive','On Leave','Suspended'] as $s): ?>
          <option <?= $v('employment_status') === $s ? 'selected' : '' ?>><?= $s ?></option>
        <?php endforeach; ?>
      </select></div>
    <div class="field"><label class="f_label">Date hired</label>
      <input class="form-control" type="date" name="hire_date" value="<?= e($v('hire_date')) ?>"></div>
    <div class="field"><label class="f_label">Basic salary (RWF)</label>
      <input class="form-control" type="number" name="basic_salary" min="0" step="1000" value="<?= e($v('basic_salary')) ?>"><?= $err('basic_salary') ?></div>
  </div>

  <div class="section-title">Emergency contact &amp; notes</div>
  <div class="form-row">
    <div class="field"><label class="f_label">Emergency contact name</label>
      <input class="form-control" name="emergency_contact_name" value="<?= e($v('emergency_contact_name')) ?>"></div>
    <div class="field"><label class="f_label">Emergency contact phone</label>
      <input class="form-control" name="emergency_contact_phone" value="<?= e($v('emergency_contact_phone')) ?>"></div>
  </div>
  <div class="field"><label class="f_label">Additional notes</label>
    <textarea class="form-control" name="notes" rows="3"><?= e($v('notes')) ?></textarea></div>

  <div class="actions">
    <button class="btn btn-primary"><?= $empId ? 'Save changes' : 'Register employee' ?></button>
    <a class="btn btn-outline" href="index.php">Cancel</a>
  </div>
</form>
<script>
(function(){
  var dept = document.getElementById('departmentSelect');
  var pos = document.getElementById('positionSelect');
  function filterPositions(){
    var d = dept.value;
    Array.prototype.forEach.call(pos.options, function(o){
      if(!o.value) return;
      o.hidden = d !== '' && o.dataset.dept !== d;
      if(o.hidden && o.selected) pos.value = '';
    });
  }
  dept.addEventListener('change', filterPositions);
  filterPositions();
})();
</script>
