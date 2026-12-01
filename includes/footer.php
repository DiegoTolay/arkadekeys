<?php
/** includes/footer.php · cierra la página. $scripts: scripts extra (ruta desde public/). */
$raiz = $raiz ?? '';
$scripts = $scripts ?? [];
$yo = usuarioActual();
$publica = $publica ?? false;
?>
      </main>
<?php if ($publica || !$yo): ?>
      <footer class="pie"><span class="ak-etiqueta">ArkadeKeys · Proyecto final · Diseño de Interface · IES N° 11</span></footer>
    </div>
<?php else: ?>
      <footer class="pie">
        <span class="ak-etiqueta">ArkadeKeys · Proyecto final · Diseño de Interface · IES N° 11</span>
        <span class="ak-etiqueta">Panel, roles y tiempo real</span>
      </footer>
    </div>
  </div>

  <!-- Avisos emergentes: ws.js los crea cuando llega una notificación -->
  <div class="toast-container position-fixed bottom-0 end-0 p-3" id="zonaToasts" aria-live="polite"></div>
<?php endif; ?>

  <script src="<?= h($raiz) ?>assets/vendor/bootstrap.bundle.min.js"></script>
<?php foreach ($scripts as $s): ?>
  <script src="<?= h($raiz . $s) ?>"></script>
<?php endforeach; ?>
<?php if ($yo && !$publica): ?>  <script src="<?= h($raiz) ?>assets/js/ws.js"></script>
<?php endif; ?>
  <script src="<?= h($raiz) ?>assets/js/scripts.js"></script>
</body>
</html>
