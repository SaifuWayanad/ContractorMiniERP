<?php $__env->startSection('title', 'Edit Project'); ?>

<?php $__env->startSection('content'); ?>
<div class="row justify-content-center">
    <div class="col-lg-9">
        <div class="card">
            <div class="card-header d-flex align-items-center gap-2">
                <a href="<?php echo e(route('projects.show', $project['id'] ?? 0)); ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left"></i></a>
                <span><i class="bi bi-pencil me-2"></i>Edit Project: <?php echo e($project['projectName'] ?? ''); ?></span>
            </div>
            <div class="card-body">
                <form method="POST" action="<?php echo e(route('projects.update', $project['id'] ?? 0)); ?>" id="projectEditForm">
                    <?php echo csrf_field(); ?>
                    <?php echo method_field('PUT'); ?>

                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label fw-semibold">Project Name <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control <?php $__errorArgs = ['name'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?> is-invalid <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>" value="<?php echo e(old('name', $project['projectName'] ?? '')); ?>" required>
                            <?php $__errorArgs = ['name'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><div class="invalid-feedback"><?php echo e($message); ?></div><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Budget</label>
                            <div class="input-group">
                                <span class="input-group-text">$</span>
                                <input type="number" step="0.01" name="budget" class="form-control <?php $__errorArgs = ['budget'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?> is-invalid <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>" value="<?php echo e(old('budget', $project['budget'] ?? '')); ?>">
                                <?php $__errorArgs = ['budget'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><div class="invalid-feedback"><?php echo e($message); ?></div><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Customer <span class="text-danger">*</span></label>
                            <?php $selCustomer = old('customerId') ? '' : ($project['customerName'] ?? ''); ?>
                            <div class="cs-wrapper" id="customerSelectWrapper">
                                <div class="cs-trigger <?php $__errorArgs = ['customerId'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?> is-invalid <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>" tabindex="0">
                                    <span class="cs-value <?php echo e($selCustomer ? '' : 'cs-placeholder'); ?>"><?php echo e($selCustomer ?: 'Select a customer...'); ?></span>
                                    <i class="bi bi-chevron-down cs-arrow"></i>
                                </div>
                                <div class="cs-panel">
                                    <div class="cs-search-wrap"><i class="bi bi-search"></i><input type="text" class="cs-search" placeholder="Search..."></div>
                                    <div class="cs-list">
                                        <?php $customerItems = $customers['items'] ?? $customers['data'] ?? []; ?>
                                        <?php $__empty_1 = true; $__currentLoopData = $customerItems; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $cust): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                            <?php $c = is_array($cust) ? $cust : []; ?>
                                            <div class="cs-item" data-value="<?php echo e($c['id'] ?? ''); ?>"><?php echo e($c['customerName'] ?? ''); ?></div>
                                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                            <div class="cs-item no-data">No customers available</div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="cs-footer">
                                        <button type="button" class="cs-add-btn" data-bs-toggle="modal" data-bs-target="#addCustomerModal">
                                            <i class="bi bi-plus"></i> Add new customer
                                        </button>
                                    </div>
                                </div>
                                <input type="hidden" name="customerId" id="customerSelectInput" value="<?php echo e(old('customerId', $project['customerId'] ?? ($project['customer']['id'] ?? ''))); ?>">
                            </div>
                            <?php $__errorArgs = ['customerId'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><div class="text-danger small mt-1"><?php echo e($message); ?></div><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Location <span class="text-danger">*</span></label>
                            <?php $selLocation = old('locationId') ? '' : ($project['locationName'] ?? ''); ?>
                            <div class="cs-wrapper" id="locationSelectWrapper">
                                <div class="cs-trigger <?php $__errorArgs = ['locationId'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?> is-invalid <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>" tabindex="0">
                                    <span class="cs-value <?php echo e($selLocation ? '' : 'cs-placeholder'); ?>"><?php echo e($selLocation ?: 'Select a location...'); ?></span>
                                    <i class="bi bi-chevron-down cs-arrow"></i>
                                </div>
                                <div class="cs-panel">
                                    <div class="cs-search-wrap"><i class="bi bi-search"></i><input type="text" class="cs-search" placeholder="Search..."></div>
                                    <div class="cs-list">
                                        <?php $locationItems = $locations['items'] ?? $locations['data'] ?? []; ?>
                                        <?php $__empty_1 = true; $__currentLoopData = $locationItems; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $loc): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                            <?php $l = is_array($loc) ? $loc : []; ?>
                                            <div class="cs-item" data-value="<?php echo e($l['id'] ?? ''); ?>"><?php echo e($l['locationName'] ?? ''); ?></div>
                                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                            <div class="cs-item no-data">No locations available</div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="cs-footer">
                                        <button type="button" class="cs-add-btn" data-bs-toggle="modal" data-bs-target="#addLocationModal">
                                            <i class="bi bi-plus"></i> Add new location
                                        </button>
                                    </div>
                                </div>
                                <input type="hidden" name="locationId" id="locationSelectInput" value="<?php echo e(old('locationId', $project['locationId'] ?? ($project['location']['id'] ?? ''))); ?>">
                            </div>
                            <?php $__errorArgs = ['locationId'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><div class="text-danger small mt-1"><?php echo e($message); ?></div><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                        </div>

                        <div class="col-12">
                            <label class="form-label fw-semibold">Project Address</label>
                            <input type="text" name="address" class="form-control <?php $__errorArgs = ['address'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?> is-invalid <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>" value="<?php echo e(old('address', $project['projectAddress'] ?? '')); ?>">
                            <?php $__errorArgs = ['address'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><div class="invalid-feedback"><?php echo e($message); ?></div><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Start Date</label>
                            <input type="date" name="startDate" id="startDate" class="form-control <?php $__errorArgs = ['startDate'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?> is-invalid <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>" value="<?php echo e(old('startDate', $project['startDate'] ?? '')); ?>">
                            <?php $__errorArgs = ['startDate'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><div class="invalid-feedback"><?php echo e($message); ?></div><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label fw-semibold">End Date</label>
                            <input type="date" name="endDate" id="endDate" class="form-control <?php $__errorArgs = ['endDate'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?> is-invalid <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>" value="<?php echo e(old('endDate', $project['endDate'] ?? '')); ?>">
                            <?php $__errorArgs = ['endDate'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><div class="invalid-feedback"><?php echo e($message); ?></div><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Status</label>
                            <?php $isArchived = old('isArchived', $project['isArchived'] ?? false); ?>
                            <select name="isArchived" class="form-select">
                                <option value="0" <?php echo e(!$isArchived ? 'selected' : ''); ?>>Active</option>
                                <option value="1" <?php echo e($isArchived ? 'selected' : ''); ?>>Archived</option>
                            </select>
                        </div>

                        <div class="col-12">
                            <label class="form-label fw-semibold">Description</label>
                            <textarea name="description" class="form-control <?php $__errorArgs = ['description'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?> is-invalid <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>" rows="3"><?php echo e(old('description', $project['description'] ?? '')); ?></textarea>
                            <?php $__errorArgs = ['description'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><div class="invalid-feedback"><?php echo e($message); ?></div><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                        </div>

                        <?php if((session('auth_user')['role'] ?? '') === 'Admin'): ?>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Assigned Contractor <span class="text-muted">(optional)</span></label>
                            <div class="cs-wrapper" id="contractorSelectWrapper">
                                <div class="cs-trigger" tabindex="0">
                                    <span class="cs-value cs-placeholder">None (unassigned)</span>
                                    <i class="bi bi-chevron-down cs-arrow"></i>
                                </div>
                                <div class="cs-panel">
                                    <div class="cs-search-wrap"><i class="bi bi-search"></i><input type="text" class="cs-search" placeholder="Search contractors..."></div>
                                    <div class="cs-list" id="contractorList">
                                        <div class="cs-item" data-value="">None (unassigned)</div>
                                        <div class="cs-item no-data" id="contractorsLoading">Loading...</div>
                                    </div>
                                </div>
                                <input type="hidden" name="assignedUserId" id="contractorSelectInput" value="<?php echo e(old('assignedUserId', $project['assignedUserId'] ?? '')); ?>">
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>

                    <div class="mt-4 d-flex gap-2">
                        <button type="submit" class="btn btn-primary"><i class="bi bi-check-circle me-2"></i>Update Project</button>
                        <a href="<?php echo e(route('projects.show', $project['id'] ?? 0)); ?>" class="btn btn-outline-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Add Customer Modal -->
<div class="modal fade" id="addCustomerModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add New Customer</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="customerModalError" class="alert alert-danger d-none"></div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Name <span class="text-danger">*</span></label>
                    <input type="text" id="newCustomerName" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Phone</label>
                    <input type="text" id="newCustomerPhone" class="form-control">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="saveCustomerBtn">Save</button>
            </div>
        </div>
    </div>
</div>

<!-- Add Location Modal -->
<div class="modal fade" id="addLocationModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add New Location</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="locationModalError" class="alert alert-danger d-none"></div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Name <span class="text-danger">*</span></label>
                    <input type="text" id="newLocationName" class="form-control" required>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="saveLocationBtn">Save</button>
            </div>
        </div>
    </div>
</div>
<?php $__env->stopSection(); ?>

<?php $__env->startSection('scripts'); ?>
<script>
const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

new CustomSelect('customerSelectWrapper');
new CustomSelect('locationSelectWrapper');

document.getElementById('endDate').addEventListener('change', function() {
    const start = document.getElementById('startDate').value;
    if (start && this.value && this.value < start) {
        this.setCustomValidity('End date must be on or after start date');
    } else {
        this.setCustomValidity('');
    }
});

document.getElementById('saveCustomerBtn').addEventListener('click', async function() {
    const name = document.getElementById('newCustomerName').value.trim();
    const errDiv = document.getElementById('customerModalError');
    if (!name) { errDiv.textContent = 'Name is required.'; errDiv.classList.remove('d-none'); return; }
    errDiv.classList.add('d-none');
    this.disabled = true;
    try {
        const resp = await fetch('/api-proxy/customers', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
            body: JSON.stringify({ customerName: name, phoneNumber: document.getElementById('newCustomerPhone').value })
        });
        const data = await resp.json();
        if (!resp.ok) { errDiv.textContent = data.error || 'Failed.'; errDiv.classList.remove('d-none'); }
        else {
            csRegistry['customerSelectWrapper'].addOption(data.id, data.customerName);
            bootstrap.Modal.getInstance(document.getElementById('addCustomerModal')).hide();
            document.getElementById('newCustomerName').value = '';
        }
    } catch(e) { errDiv.textContent = 'Connection error.'; errDiv.classList.remove('d-none'); }
    this.disabled = false;
});

document.getElementById('saveLocationBtn').addEventListener('click', async function() {
    const name = document.getElementById('newLocationName').value.trim();
    const errDiv = document.getElementById('locationModalError');
    if (!name) { errDiv.textContent = 'Name is required.'; errDiv.classList.remove('d-none'); return; }
    errDiv.classList.add('d-none');
    this.disabled = true;
    try {
        const resp = await fetch('/api-proxy/locations', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
            body: JSON.stringify({ locationName: name })
        });
        const data = await resp.json();
        if (!resp.ok) { errDiv.textContent = data.error || 'Failed.'; errDiv.classList.remove('d-none'); }
        else {
            csRegistry['locationSelectWrapper'].addOption(data.id, data.locationName);
            bootstrap.Modal.getInstance(document.getElementById('addLocationModal')).hide();
            document.getElementById('newLocationName').value = '';
        }
    } catch(e) { errDiv.textContent = 'Connection error.'; errDiv.classList.remove('d-none'); }
    this.disabled = false;
});

// Load contractors
(function() {
    const csWrap = document.getElementById('contractorSelectWrapper');
    if (!csWrap) return;
    const cs = new CustomSelect('contractorSelectWrapper');
    const loading = document.getElementById('contractorsLoading');
    const currentVal = '<?php echo e(old('assignedUserId', $project['assignedUserId'] ?? '')); ?>';
    fetch('/api-proxy/contractors')
        .then(r => r.json())
        .then(contractors => {
            if (loading) loading.remove();
            if (!Array.isArray(contractors) || contractors.length === 0) {
                const nd = document.createElement('div');
                nd.className = 'cs-item no-data';
                nd.textContent = 'No contractors available';
                cs.list.appendChild(nd);
                return;
            }
            contractors.forEach(c => {
                const item = document.createElement('div');
                item.className = 'cs-item';
                item.dataset.value = String(c.id);
                item.textContent = c.fullName + ' (' + c.username + ')';
                cs.list.appendChild(item);
            });
            cs._updateSearch();
            if (currentVal) { const it = cs.list.querySelector('[data-value="' + CSS.escape(currentVal) + '"]'); if (it) cs._select(currentVal, it.textContent.trim()); }
        })
        .catch(() => { if (loading) loading.textContent = 'Could not load contractors'; });
})();

let formDirty = false;
document.getElementById('projectEditForm').addEventListener('input', () => formDirty = true);
window.addEventListener('beforeunload', e => { if (formDirty) { e.preventDefault(); e.returnValue = ''; } });
document.getElementById('projectEditForm').addEventListener('submit', () => formDirty = false);
</script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH /Users/thasna/Personal/BuildTrack/frontend/resources/views/projects/edit.blade.php ENDPATH**/ ?>