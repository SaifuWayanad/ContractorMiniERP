<?php $__env->startSection('title', 'Purchases'); ?>

<?php $__env->startSection('content'); ?>
<?php
    $items = $purchases['data'] ?? $purchases['items'] ?? (is_array($purchases) && !isset($purchases['id']) ? array_values($purchases) : []);
    $pagination = $purchases['pagination'] ?? $purchases['meta'] ?? null;
?>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span><i class="bi bi-cart3 me-2"></i>Purchases</span>
        <a href="<?php echo e(route('purchases.create')); ?>" class="btn btn-primary btn-sm">
            <i class="bi bi-plus-circle me-1"></i>Add Purchase
        </a>
    </div>

    <?php if($error): ?>
        <div class="px-3 pt-3">
            <div class="alert alert-warning mb-0"><i class="bi bi-exclamation-triangle me-2"></i><?php echo e($error); ?></div>
        </div>
    <?php endif; ?>

    <div class="card-body p-0">
        <?php if(empty($items)): ?>
            <div class="empty-state">
                <i class="bi bi-cart3 d-block"></i>
                <p>No purchases found.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Project</th>
                            <th>Customer</th>
                            <th>Product</th>
                            <th class="text-end">Qty</th>
                            <th class="text-end">Rate</th>
                            <th class="text-end">Total</th>
                            <th class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $__currentLoopData = $items; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $purchase): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <tr>
                            <td><?php echo e(isset($purchase['purchaseDate']) ? date('d M Y', strtotime($purchase['purchaseDate'])) : '—'); ?></td>
                            <td><?php echo e($purchase['projectName'] ?? '—'); ?></td>
                            <td><?php echo e($purchase['customerName'] ?? '—'); ?></td>
                            <td><?php echo e($purchase['productName'] ?? '—'); ?></td>
                            <td class="text-end" style="font-variant-numeric:tabular-nums;"><?php echo e($purchase['quantity'] ?? '—'); ?></td>
                            <td class="text-end" style="font-variant-numeric:tabular-nums;"><?php echo e(isset($purchase['unitAmount']) ? number_format((float)$purchase['unitAmount'], 2) : '—'); ?></td>
                            <td class="text-end fw-semibold" style="font-variant-numeric:tabular-nums;color:#1a3a5c;"><?php echo e(isset($purchase['lineTotal']) ? number_format((float)$purchase['lineTotal'], 2) : '—'); ?></td>
                            <td class="text-center" style="white-space:nowrap;">
                                <a href="<?php echo e(route('purchases.edit', $purchase['id'])); ?>" class="btn-action me-1" title="Edit">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                <form action="<?php echo e(route('purchases.destroy', $purchase['id'])); ?>" method="POST" class="d-inline delete-form" data-confirm-message="Are you sure you want to delete this purchase?">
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

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH /Users/thasna/Personal/BuildTrack/frontend/resources/views/purchases/index.blade.php ENDPATH**/ ?>