<?php $__env->startSection('title', 'Add Purchase'); ?>

<?php $__env->startSection('content'); ?>
<div class="row justify-content-center">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header d-flex align-items-center gap-2">
                <a href="<?php echo e(route('purchases.index')); ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left"></i></a>
                <span><i class="bi bi-cart3 me-2"></i>Record Purchase</span>
            </div>
            <div class="card-body">
                <form method="POST" action="<?php echo e(route('purchases.store')); ?>">
                    <?php echo csrf_field(); ?>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Project <span class="text-danger">*</span></label>
                            <div class="cs-wrapper" id="projectSelectWrapper">
                                <div class="cs-trigger <?php $__errorArgs = ['projectId'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?> is-invalid <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>" tabindex="0">
                                    <span class="cs-value cs-placeholder">Select a project...</span>
                                    <i class="bi bi-chevron-down cs-arrow"></i>
                                </div>
                                <div class="cs-panel">
                                    <div class="cs-search-wrap"><i class="bi bi-search"></i><input type="text" class="cs-search" placeholder="Search..."></div>
                                    <div class="cs-list">
                                        <?php $projectItems = $projects['items'] ?? $projects['data'] ?? []; ?>
                                        <?php $__empty_1 = true; $__currentLoopData = $projectItems; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $proj): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                            <?php $pr = is_array($proj) ? $proj : []; ?>
                                            <div class="cs-item" data-value="<?php echo e($pr['id'] ?? $pr['Id'] ?? ''); ?>"><?php echo e($pr['projectName'] ?? $pr['ProjectName'] ?? ''); ?></div>
                                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                            <div class="cs-item no-data">No projects available — create a project first</div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <input type="hidden" name="projectId" id="projectSelectInput" value="<?php echo e(old('projectId', $preselectedProject['id'] ?? '')); ?>">
                            </div>
                            <?php $__errorArgs = ['projectId'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><div class="text-danger small mt-1"><?php echo e($message); ?></div><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Customer</label>
                            <input type="text" id="customerDisplay" class="form-control bg-light" readonly
                                value="<?php echo e($preselectedProject['customerName'] ?? ($preselectedProject['customer']['name'] ?? '')); ?>"
                                placeholder="Auto-populated from project">
                            <input type="hidden" name="customerId" id="customerIdInput"
                                value="<?php echo e($preselectedProject['customerId'] ?? ($preselectedProject['customer']['id'] ?? '')); ?>">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Product <span class="text-danger">*</span></label>
                            <div class="cs-wrapper" id="productSelectWrapper">
                                <div class="cs-trigger <?php $__errorArgs = ['productId'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?> is-invalid <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>" tabindex="0">
                                    <span class="cs-value cs-placeholder">Select a product...</span>
                                    <i class="bi bi-chevron-down cs-arrow"></i>
                                </div>
                                <div class="cs-panel">
                                    <div class="cs-search-wrap"><i class="bi bi-search"></i><input type="text" class="cs-search" placeholder="Search..."></div>
                                    <div class="cs-list">
                                        <?php $productItems = $products['items'] ?? $products['data'] ?? []; ?>
                                        <?php $__empty_1 = true; $__currentLoopData = $productItems; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $prod): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                            <?php $p = is_array($prod) ? $prod : []; ?>
                                            <div class="cs-item" data-value="<?php echo e($p['id'] ?? $p['Id'] ?? ''); ?>"><?php echo e($p['productName'] ?? $p['ProductName'] ?? ''); ?><?php echo e(!empty($p['unitOfMeasure'] ?? $p['UnitOfMeasure'] ?? '') ? ' (' . ($p['unitOfMeasure'] ?? $p['UnitOfMeasure']) . ')' : ''); ?></div>
                                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                            <div class="cs-item no-data">No products yet</div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="cs-footer">
                                        <button type="button" class="cs-add-btn" data-bs-toggle="modal" data-bs-target="#addProductModal">
                                            <i class="bi bi-plus"></i> Add new product
                                        </button>
                                    </div>
                                </div>
                                <input type="hidden" name="productId" id="productSelectInput" value="<?php echo e(old('productId')); ?>">
                            </div>
                            <?php $__errorArgs = ['productId'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><div class="text-danger small mt-1"><?php echo e($message); ?></div><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Purchase Date <span class="text-danger">*</span></label>
                            <input type="date" name="date" class="form-control <?php $__errorArgs = ['date'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?> is-invalid <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>" value="<?php echo e(old('date', date('Y-m-d'))); ?>" required>
                            <?php $__errorArgs = ['date'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><div class="invalid-feedback"><?php echo e($message); ?></div><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Quantity <span class="text-danger">*</span></label>
                            <input type="number" step="0.01" name="quantity" id="qtyInput" class="form-control <?php $__errorArgs = ['quantity'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?> is-invalid <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>" value="<?php echo e(old('quantity')); ?>" required>
                            <?php $__errorArgs = ['quantity'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><div class="invalid-feedback"><?php echo e($message); ?></div><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Unit Rate <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text">$</span>
                                <input type="number" step="0.01" name="unitRate" id="rateInput" class="form-control <?php $__errorArgs = ['unitRate'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?> is-invalid <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>" value="<?php echo e(old('unitRate')); ?>" required>
                                <?php $__errorArgs = ['unitRate'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><div class="invalid-feedback"><?php echo e($message); ?></div><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                            </div>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Line Total</label>
                            <div class="input-group">
                                <span class="input-group-text">$</span>
                                <input type="text" id="lineTotalDisplay" class="form-control bg-light fw-bold" readonly placeholder="0.00">
                            </div>
                            <small class="text-muted">Calculated automatically</small>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Reference / Invoice #</label>
                            <input type="text" name="reference" class="form-control <?php $__errorArgs = ['reference'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?> is-invalid <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>" value="<?php echo e(old('reference')); ?>">
                            <?php $__errorArgs = ['reference'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><div class="invalid-feedback"><?php echo e($message); ?></div><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Supplier</label>
                            <input type="text" name="supplier" class="form-control <?php $__errorArgs = ['supplier'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?> is-invalid <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>" value="<?php echo e(old('supplier')); ?>">
                            <?php $__errorArgs = ['supplier'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><div class="invalid-feedback"><?php echo e($message); ?></div><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                        </div>

                        <div class="col-12">
                            <label class="form-label fw-semibold">Notes</label>
                            <textarea name="notes" class="form-control <?php $__errorArgs = ['notes'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?> is-invalid <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>" rows="2"><?php echo e(old('notes')); ?></textarea>
                            <?php $__errorArgs = ['notes'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><div class="invalid-feedback"><?php echo e($message); ?></div><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                        </div>
                    </div>

                    <div class="mt-4 d-flex gap-2">
                        <button type="submit" class="btn btn-primary"><i class="bi bi-check-circle me-2"></i>Save Purchase</button>
                        <a href="<?php echo e(route('purchases.index')); ?>" class="btn btn-outline-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Add Product Modal -->
<div class="modal fade" id="addProductModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add New Product</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="productModalError" class="alert alert-danger d-none"></div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Name <span class="text-danger">*</span></label>
                    <input type="text" id="newProductName" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Unit</label>
                    <input type="text" id="newProductUnit" class="form-control" placeholder="pcs, kg, m...">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="saveProductBtn">Save</button>
            </div>
        </div>
    </div>
</div>
<?php $__env->stopSection(); ?>

<?php $__env->startSection('scripts'); ?>
<script>
const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

new CustomSelect('projectSelectWrapper');
new CustomSelect('productSelectWrapper');

document.querySelector('form').addEventListener('submit', function(e) {
    const projectId = document.getElementById('projectSelectInput').value;
    const productId = document.getElementById('productSelectInput').value;
    let errors = [];
    if (!projectId) errors.push('Please select a project.');
    if (!productId) errors.push('Please select a product.');
    if (errors.length) {
        e.preventDefault();
        let container = document.getElementById('clientValidationErrors');
        if (!container) {
            container = document.createElement('div');
            container.id = 'clientValidationErrors';
            container.className = 'alert alert-danger mb-3';
            this.querySelector('.row.g-3').before(container);
        }
        container.innerHTML = errors.map(m => `<div>${m}</div>`).join('');
    }
});

// Auto-populate customer from project
document.getElementById('projectSelectInput').addEventListener('change', async function() {
    const id = this.value;
    const display = document.getElementById('customerDisplay');
    const hidden = document.getElementById('customerIdInput');
    if (!id) { display.value = ''; hidden.value = ''; return; }
    try {
        const resp = await fetch('/api-proxy/projects/' + id);
        const data = await resp.json();
        display.value = data.customerName || '';
        hidden.value = data.customerId || '';
    } catch(e) { display.value = ''; hidden.value = ''; }
});

// Auto-calculate line total
function calcTotal() {
    const qty = parseFloat(document.getElementById('qtyInput').value) || 0;
    const rate = parseFloat(document.getElementById('rateInput').value) || 0;
    document.getElementById('lineTotalDisplay').value = (qty * rate).toFixed(2);
}
document.getElementById('qtyInput').addEventListener('input', calcTotal);
document.getElementById('rateInput').addEventListener('input', calcTotal);

// Trigger customer populate if project pre-selected
if (document.getElementById('projectSelectInput').value) {
    document.getElementById('projectSelectInput').dispatchEvent(new Event('change'));
}

// Add Product
document.getElementById('saveProductBtn').addEventListener('click', async function() {
    const name = document.getElementById('newProductName').value.trim();
    const errDiv = document.getElementById('productModalError');
    if (!name) { errDiv.textContent = 'Name is required.'; errDiv.classList.remove('d-none'); return; }
    errDiv.classList.add('d-none');
    this.disabled = true;
    try {
        const resp = await fetch('/api-proxy/products', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
            body: JSON.stringify({ productName: name, unitOfMeasure: document.getElementById('newProductUnit').value })
        });
        const data = await resp.json();
        if (!resp.ok) {
            const msg = data.error || (data.errors ? Object.values(data.errors).flat().join(' ') : null) || 'Failed.';
            errDiv.textContent = msg; errDiv.classList.remove('d-none');
        } else {
            const label = (data.productName || data.ProductName) + ((data.unitOfMeasure || data.UnitOfMeasure) ? ' (' + (data.unitOfMeasure || data.UnitOfMeasure) + ')' : '');
            csRegistry['productSelectWrapper'].addOption(data.id || data.Id, label);
            bootstrap.Modal.getInstance(document.getElementById('addProductModal')).hide();
            document.getElementById('newProductName').value = '';
            document.getElementById('newProductUnit').value = '';
        }
    } catch(e) { errDiv.textContent = 'Connection error.'; errDiv.classList.remove('d-none'); }
    this.disabled = false;
});
</script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH /Users/thasna/Personal/BuildTrack/frontend/resources/views/purchases/create.blade.php ENDPATH**/ ?>