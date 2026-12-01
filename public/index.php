<?php
/** public/index.php · inicio. Con sesión lleva al panel; sin sesión explica el sistema. */
require_once __DIR__ . '/../app/inicio.php';

if (usuarioActual()) redirigir(paginaInicial(usuarioActual()['rol']));

$titulo = 'Inicio';
$publica = true;
$raiz = '';
include INCLUDES . '/header.php';
?>
<section class="portada">
  <p class="ak-etiqueta">Juegos físicos y digitales</p>
  <h1 class="ak-titulo titulo-pagina">Tu pedido avanza.<br>Te enterás<br>al instante.</h1>
  <p class="bajada">Comprás juegos físicos o digitales. Cuando el vendedor confirma el pago, tu código de activación aparece en la pantalla sin recargar nada. Y si tenés una duda, le escribís a la tienda por el chat.</p>
  <div class="d-flex flex-wrap gap-2 mt-3">
    <a href="login.php" class="ak-btn ak-btn--rojo">Ingresar</a>
    <a href="registro.php" class="ak-btn ak-btn--linea">Crear cuenta</a>
  </div>
</section>

<section class="pasos mt-5" aria-label="Cómo funciona">
  <article><span class="ak-etiqueta">01</span><h2>Comprás</h2><p>Elegís un juego, físico o digital, y hacés el pedido.</p></article>
  <article><span class="ak-etiqueta">02</span><h2>La tienda se entera</h2><p>El personal recibe el aviso en el momento, en su propia pantalla.</p></article>
  <article><span class="ak-etiqueta">03</span><h2>Recibís el código</h2><p>Al confirmar el pago, el código de activación llega a tu panel.</p></article>
</section>
<?php include INCLUDES . '/footer.php'; ?>
