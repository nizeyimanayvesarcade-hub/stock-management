</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    </div><!-- /.content-area -->
  </div><!-- /.main-content -->
</div><!-- /.app-layout -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>
// Theme toggle logic
(function() {
  const toggleBtn = document.getElementById('themeToggle');
  if (!toggleBtn) return;
  const html = document.documentElement;
  const body = document.body;

  const savedTheme = localStorage.getItem('theme');
  if (savedTheme === 'dark') {
    html.setAttribute('data-bs-theme', 'dark');
    body.classList.add('dark-mode');
    toggleBtn.textContent = '☀️';
  } else {
    html.setAttribute('data-bs-theme', 'light');
    body.classList.remove('dark-mode');
    toggleBtn.textContent = '🌙';
  }

  toggleBtn.addEventListener('click', function() {
    if (body.classList.contains('dark-mode')) {
      html.setAttribute('data-bs-theme', 'light');
      body.classList.remove('dark-mode');
      localStorage.setItem('theme', 'light');
      toggleBtn.textContent = '🌙';
    } else {
      html.setAttribute('data-bs-theme', 'dark');
      body.classList.add('dark-mode');
      localStorage.setItem('theme', 'dark');
      toggleBtn.textContent = '☀️';
    }
  });
})();
</script>

</body>
</html>
