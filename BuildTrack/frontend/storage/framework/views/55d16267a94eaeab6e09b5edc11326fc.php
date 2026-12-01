<?php
    $currentPage = $pagination['currentPage'] ?? $pagination['page'] ?? $pagination['current_page'] ?? 1;
    $totalPages  = $pagination['totalPages']  ?? $pagination['total_pages']  ?? $pagination['lastPage'] ?? $pagination['last_page'] ?? 1;
    $pageSize    = $pagination['pageSize']    ?? $pagination['page_size']    ?? $pagination['perPage']  ?? $pagination['per_page']  ?? 20;
    $total       = $pagination['total']       ?? $pagination['totalItems']   ?? null;

    $rangeStart  = $total !== null ? (($currentPage - 1) * $pageSize) + 1 : null;
    $rangeEnd    = $total !== null ? min($currentPage * $pageSize, $total)  : null;
    $localCount  = $localCount ?? null;
?>

<div class="d-flex justify-content-between align-items-center px-4 py-2 border-top" style="background:#fafafa;">
    <small class="text-muted" style="font-size:0.72rem;">
        <?php if($total !== null && $rangeEnd !== null): ?>
            <?php if($totalPages <= 1): ?>
                Showing <?php echo e($total); ?> <?php echo e($total == 1 ? 'record' : 'records'); ?>

            <?php else: ?>
                Showing <?php echo e($rangeStart); ?>–<?php echo e($rangeEnd); ?> of <?php echo e($total); ?>

            <?php endif; ?>
        <?php elseif($localCount !== null): ?>
            <?php echo e($localCount); ?> <?php echo e($localCount == 1 ? 'record' : 'records'); ?>

        <?php endif; ?>
    </small>

    <?php if($totalPages > 1): ?>
    <nav>
        <ul class="pagination pagination-sm mb-0">
            <li class="page-item <?php echo e($currentPage <= 1 ? 'disabled' : ''); ?>">
                <a class="page-link" href="<?php echo e(request()->fullUrlWithQuery(['page' => $currentPage - 1])); ?>">
                    <i class="bi bi-chevron-left"></i>
                </a>
            </li>
            <?php for($p = max(1, $currentPage - 2); $p <= min($totalPages, $currentPage + 2); $p++): ?>
                <li class="page-item <?php echo e($p == $currentPage ? 'active' : ''); ?>">
                    <a class="page-link" href="<?php echo e(request()->fullUrlWithQuery(['page' => $p])); ?>"><?php echo e($p); ?></a>
                </li>
            <?php endfor; ?>
            <li class="page-item <?php echo e($currentPage >= $totalPages ? 'disabled' : ''); ?>">
                <a class="page-link" href="<?php echo e(request()->fullUrlWithQuery(['page' => $currentPage + 1])); ?>">
                    <i class="bi bi-chevron-right"></i>
                </a>
            </li>
        </ul>
    </nav>
    <?php endif; ?>
</div>
<?php /**PATH /Users/thasna/Personal/BuildTrack/frontend/resources/views/_partials/pagination.blade.php ENDPATH**/ ?>