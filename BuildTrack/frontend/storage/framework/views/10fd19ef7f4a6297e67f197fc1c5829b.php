<?php $__env->startSection('title', 'Customers'); ?>

<?php $__env->startSection('content'); ?>
<?php
    $items = $customers['data'] ?? $customers['items'] ?? (is_array($customers) && !isset($customers['id']) ? array_values($customers) : []);
    $pagination = $customers['pagination'] ?? $customers['meta'] ?? null;
?>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span><i class="bi bi-people me-2"></i>Customers</span>
        <a href="<?php echo e(route('customers.create')); ?>" class="btn btn-primary btn-sm">
            <i class="bi bi-plus-circle me-1"></i>Add Customer
        </a>
    </div>

    <div class="search-bar">
        <form method="GET" action="<?php echo e(route('customers.index')); ?>" id="searchForm" class="d-flex gap-2 align-items-center">
            <div class="input-group input-group-sm" style="max-width:380px;">
                <span class="input-group-text"><i class="bi bi-search text-muted"></i></span>
                <input type="text" name="search" class="form-control" placeholder="Search by name, phone…" value="<?php echo e(request('search')); ?>">
            </div>
            <?php if(request('search')): ?>
                <a href="<?php echo e(route('customers.index')); ?>" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-x-circle me-1"></i>Reset
                </a>
            <?php endif; ?>
        </form>
    </div>

    <?php if($error): ?>
        <div class="px-3 pt-3">
            <div class="alert alert-warning mb-0"><i class="bi bi-exclamation-triangle me-2"></i><?php echo e($error); ?></div>
        </div>
    <?php endif; ?>

    <div class="card-body p-0">
        <?php if(empty($items)): ?>
            <div class="empty-state">
                <i class="bi bi-people d-block"></i>
                <p>No customers found.</p>
                <a href="<?php echo e(route('customers.create')); ?>" class="btn btn-primary btn-sm">Add First Customer</a>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Phone</th>
                            <th>Address</th>
                            <th>Location</th>
                            <th class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $__currentLoopData = $items; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $customer): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <?php if(empty($customer['customerName'])): ?> <?php continue; ?> <?php endif; ?>
                        <tr>
                            <td class="fw-semibold">
                                <a href="<?php echo e(route('customers.show', $customer['id'])); ?>"><?php echo e($customer['customerName']); ?></a>
                            </td>
                            <td><?php echo e($customer['phoneNumber'] ?? '—'); ?></td>
                            <td><?php echo e($customer['address'] ?? '—'); ?></td>
                            <td><?php echo e($customer['locationName'] ?? '—'); ?></td>
                            <td class="text-center" style="white-space:nowrap;">
                                <a href="<?php echo e(route('customers.show', $customer['id'])); ?>" class="btn-action me-1" title="View">
                                    <i class="bi bi-eye"></i>
                                </a>
                                <a href="<?php echo e(route('customers.edit', $customer['id'])); ?>" class="btn-action me-1" title="Edit">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                <form action="<?php echo e(route('customers.destroy', $customer['id'])); ?>" method="POST" class="d-inline delete-form" data-confirm-message="Are you sure you want to delete this customer?">
                                    <?php echo csrf_field(); ?>
                                    <?php echo method_field('DELETE'); ?>
                                    <button type="submit" class="btn-action btn-action-danger" title="Delete">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </tbody>
                </table>
            </div>

            <?php echo $__env->make('_partials.pagination', ['pagination' => $pagination ?? ['total' => count($items)]], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
        <?php endif; ?>
    </div>
</div>
<?php $__env->stopSection(); ?>

<?php $__env->startSection('scripts'); ?>
<script>
let _st;
const _sf = document.getElementById('searchForm');
_sf.querySelector('input[name="search"]').addEventListener('input', function() {
    clearTimeout(_st);
    _st = setTimeout(() => _sf.submit(), 500);
});
</script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH /Users/thasna/Personal/BuildTrack/frontend/resources/views/customers/index.blade.php ENDPATH**/ ?>