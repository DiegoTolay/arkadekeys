<?php
/**
 * app/pedidos.php · lógica de pedidos (TP12)
 *
 * Reglas de la tienda:
 *   - Los juegos DIGITALES se entregan con códigos de activación: al confirmar el pago se
 *     asignan tantos códigos como unidades y el pedido pasa directo a "entregado".
 *   - Los juegos FÍSICOS siguen el camino: pendiente -> pagado -> enviado -> entregado.
 *   - Se puede cancelar un pedido mientras no haya sido enviado.
 * Cada cambio corre dentro de una transacción: o se hace todo o no se hace nada.
 */

/** Devuelve el pedido con los datos del producto, o null. */
function obtenerPedido(PDO $pdo, int $id, bool $bloquear = false): ?array
{
    $sql = $pdo->prepare(
        'SELECT p.id, p.usuario_id, p.producto_id, p.cantidad, p.total, p.estado,
                pr.nombre AS juego, pr.plataforma, pr.formato
           FROM pedidos p JOIN productos pr ON pr.id = p.producto_id
          WHERE p.id = :id' . ($bloquear ? ' FOR UPDATE' : '')
    );
    $sql->execute([':id' => $id]);
    return $sql->fetch() ?: null;
}

/**
 * Aplica una acción a un pedido: 'confirmar' | 'enviar' | 'entregar' | 'cancelar'.
 * Devuelve ['ok' => bool, 'mensaje' => texto, 'pedido' => datos, 'claves' => [...]].
 */
function cambiarEstadoPedido(PDO $pdo, int $pedidoId, string $accion): array
{
    $pdo->beginTransaction();
    try {
        $p = obtenerPedido($pdo, $pedidoId, true);
        if (!$p) {
            $pdo->rollBack();
            return ['ok' => false, 'mensaje' => 'Ese pedido no existe.'];
        }
        $digital = $p['formato'] === 'Digital';
        $claves = [];

        switch ($accion) {
            case 'confirmar':
                if ($p['estado'] !== 'pendiente') return fallo($pdo, 'Solo se puede confirmar un pedido pendiente.');
                if ($digital) {
                    $claves = asignarClaves($pdo, (int) $p['producto_id'], (int) $p['cantidad'], $pedidoId);
                    if (count($claves) < (int) $p['cantidad']) return fallo($pdo, 'No quedan códigos suficientes de ese juego.');
                    $nuevo = 'entregado';
                } else {
                    $nuevo = 'pagado';
                }
                break;

            case 'enviar':
                if ($digital || $p['estado'] !== 'pagado') return fallo($pdo, 'Solo se envían pedidos físicos ya pagados.');
                $nuevo = 'enviado';
                break;

            case 'entregar':
                if ($digital || $p['estado'] !== 'enviado') return fallo($pdo, 'Solo se entregan pedidos físicos ya enviados.');
                $nuevo = 'entregado';
                break;

            case 'cancelar':
                if (!in_array($p['estado'], ['pendiente', 'pagado'], true)) return fallo($pdo, 'Ese pedido ya no se puede cancelar.');
                if (!$digital) {   // el stock físico vuelve al inventario
                    $pdo->prepare('UPDATE productos SET stock = stock + :n WHERE id = :id')
                        ->execute([':n' => $p['cantidad'], ':id' => $p['producto_id']]);
                }
                $nuevo = 'cancelado';
                break;

            default:
                return fallo($pdo, 'Acción desconocida.');
        }

        $pdo->prepare('UPDATE pedidos SET estado = :e WHERE id = :id')->execute([':e' => $nuevo, ':id' => $pedidoId]);
        $pdo->commit();
        $p['estado'] = $nuevo;
        return ['ok' => true, 'mensaje' => "Pedido #$pedidoId: ahora está $nuevo.", 'pedido' => $p, 'claves' => $claves];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'mensaje' => 'No se pudo actualizar el pedido. Intentá de nuevo.'];
    }
}

function fallo(PDO $pdo, string $mensaje): array
{
    $pdo->rollBack();
    return ['ok' => false, 'mensaje' => $mensaje];
}

/**
 * Toma $cantidad códigos disponibles del producto, los marca como vendidos y descuenta el stock.
 * Devuelve los códigos asignados (menos de $cantidad si no alcanzan; en ese caso no se modifica nada).
 */
function asignarClaves(PDO $pdo, int $productoId, int $cantidad, int $pedidoId): array
{
    $sql = $pdo->prepare(
        "SELECT id, codigo FROM claves WHERE producto_id = :p AND estado = 'disponible' ORDER BY id LIMIT $cantidad FOR UPDATE"
    );
    $sql->execute([':p' => $productoId]);
    $filas = $sql->fetchAll();
    if (count($filas) < $cantidad) {
        return array_column($filas, 'codigo');
    }
    $ids = array_column($filas, 'id');
    $marcas = implode(',', array_fill(0, count($ids), '?'));
    $pdo->prepare("UPDATE claves SET estado = 'vendida', pedido_id = ? WHERE id IN ($marcas)")->execute([$pedidoId, ...$ids]);
    $pdo->prepare('UPDATE productos SET stock = GREATEST(stock - :n, 0) WHERE id = :id')->execute([':n' => $cantidad, ':id' => $productoId]);
    return array_column($filas, 'codigo');
}

/**
 * Crea un pedido pendiente para un cliente. Devuelve ['ok' => bool, 'mensaje' => texto, 'pedido_id' => int, 'producto' => fila].
 * El precio sale de la base de datos, nunca del formulario. Los juegos físicos reservan stock al comprar;
 * en los digitales el stock (códigos) se descuenta recién cuando el vendedor confirma el pago.
 */
function crearPedido(PDO $pdo, int $usuarioId, int $productoId, int $cantidad): array
{
    if ($cantidad < 1 || $cantidad > 5) return ['ok' => false, 'mensaje' => 'Podés comprar entre 1 y 5 unidades por pedido.'];
    $pdo->beginTransaction();
    try {
        $q = $pdo->prepare('SELECT id, nombre, plataforma, formato, precio, stock FROM productos WHERE id = :id FOR UPDATE');
        $q->execute([':id' => $productoId]);
        $prod = $q->fetch();
        if (!$prod) return fallo($pdo, 'Ese juego no existe.');
        if ((int) $prod['stock'] < $cantidad) return fallo($pdo, "No hay stock suficiente de {$prod['nombre']}.");

        $pdo->prepare("INSERT INTO pedidos (usuario_id, producto_id, cantidad, total, estado, creado) VALUES (:u, :p, :c, :t, 'pendiente', NOW())")
            ->execute([':u' => $usuarioId, ':p' => $prod['id'], ':c' => $cantidad, ':t' => $prod['precio'] * $cantidad]);
        $pedidoId = (int) $pdo->lastInsertId();
        if ($prod['formato'] === 'Físico') {
            $pdo->prepare('UPDATE productos SET stock = stock - :c WHERE id = :id')->execute([':c' => $cantidad, ':id' => $prod['id']]);
        }
        $pdo->commit();
        return ['ok' => true, 'mensaje' => "Pedido #$pedidoId creado: {$prod['nombre']} x$cantidad.", 'pedido_id' => $pedidoId, 'producto' => $prod];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'mensaje' => 'No se pudo crear el pedido.'];
    }
}

/**
 * Cambia el estado de un pedido y avisa en vivo a quien corresponda:
 *   - al cliente: pago confirmado, código listo, en camino, entregado o cancelado
 *   - al personal: código por agotarse
 */
function procesarPedidoYNotificar(PDO $pdo, int $pedidoId, string $accion, int $porUsuario): array
{
    $dueno = $pdo->prepare('SELECT usuario_id FROM pedidos WHERE id = :id');
    $dueno->execute([':id' => $pedidoId]);
    $clienteId = (int) $dueno->fetchColumn();

    $r = cambiarEstadoPedido($pdo, $pedidoId, $accion);
    if (!$r['ok'] || !$clienteId) return $r;

    $p = $r['pedido'];
    $juego = "{$p['juego']} ({$p['plataforma']})";
    if ($r['claves']) {
        notificar($pdo, $clienteId, $porUsuario, 'clave', 'Tu código está listo', "Ya podés ver el código de $juego en tu biblioteca: " . implode(' · ', $r['claves']));
    } else {
        $textos = [
            'pagado' => ["Pedido #$pedidoId pagado", "Confirmamos el pago de $juego. Lo preparamos para el envío."],
            'enviado' => ["Pedido #$pedidoId en camino", "$juego ya salió hacia tu domicilio."],
            'entregado' => ["Pedido #$pedidoId entregado", "Entregamos $juego. ¡Que lo disfrutes!"],
            'cancelado' => ["Pedido #$pedidoId cancelado", "Se canceló el pedido de $juego."],
        ][$p['estado']] ?? null;
        if ($textos) notificar($pdo, $clienteId, $porUsuario, 'pedido', $textos[0], $textos[1]);
    }

    if ($r['claves']) {   // ¿quedan pocos códigos?
        $s = $pdo->prepare('SELECT stock FROM productos WHERE id = :id');
        $s->execute([':id' => $p['producto_id']]);
        $stock = (int) $s->fetchColumn();
        if ($stock <= 5) {
            foreach (idsPorRol($pdo, ['Administrador', 'Vendedor']) as $personal) {
                notificar($pdo, $personal, null, 'stock', 'Códigos por agotarse', "Quedan $stock códigos disponibles de $juego.");
            }
        }
    }
    return $r;
}
