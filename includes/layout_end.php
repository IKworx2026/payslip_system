<?php
/**
 * Closes app shell opened by layout_start.php
 */
?>
    </main>
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function toggleSidebar(open) {
  var sidebar = document.getElementById('appSidebar');
  var overlay = document.getElementById('sidebarOverlay');
  if (!sidebar) return;
  if (open === true) {
    sidebar.classList.add('open');
    overlay && overlay.classList.add('show');
  } else if (open === false) {
    sidebar.classList.remove('open');
    overlay && overlay.classList.remove('show');
  } else {
    sidebar.classList.toggle('open');
    overlay && overlay.classList.toggle('show');
  }
}

// Reload from server when returning via browser back/forward cache
// so Remaining, overdue, and payslip lists stay current.
window.addEventListener('pageshow', function (event) {
  if (event.persisted) {
    window.location.reload();
  }
});
</script>
</body>
</html>
