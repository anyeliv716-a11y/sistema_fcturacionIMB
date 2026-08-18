<?php // footer.php ?>
</main>
</div>
<script src="<?php echo $base; ?>js/app.js?v=<?php echo filemtime(__DIR__.'/../js/app.js'); ?>"></script>
<script>
document.getElementById('menuToggle').addEventListener('click', function(){
  document.getElementById('sidebar').classList.toggle('open');
});
</script>
</body>
</html>
