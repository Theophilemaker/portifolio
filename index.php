<?php
/**
 * Root Entry Point
 * Redirects to the public folder so all relative paths (CSS, JS, Images) work perfectly.
 */
header("Location: public/", true, 301); // permanent: tells Google the real homepage is /public/
exit;
?>