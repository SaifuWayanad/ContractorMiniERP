/**
 * The status to show for a dispatch, return or receipt. Verified documents stay POSTED in the
 * database (stock, rentals, billing and reports all work off POSTED) but are shown as VERIFIED.
 */
export const verifiedStatus = (doc) => (doc?.status === 'POSTED' && doc?.is_verified ? 'VERIFIED' : doc?.status)
