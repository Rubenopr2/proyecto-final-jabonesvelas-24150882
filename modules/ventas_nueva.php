<?php
// Punto de venta. Arma el carrito en el navegador y registra todo con sp_registrar_venta.
require_once __DIR__ . '/../includes/auth.php';
requiereRol('admin', 'vendedor');

$pdo = pdoActual();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerificar();
    try {
        // Reconstruimos el JSON con valores saneados (nunca se reenvía el texto del cliente tal cual)
        $crudo = json_decode($_POST['items'] ?? '[]', true);
        if (!is_array($crudo) || !$crudo) {
            throw new InvalidArgumentException('Agrega al menos un producto a la venta.');
        }
        $items = [];
        foreach ($crudo as $it) {
            $items[] = ['id_producto' => (int) ($it['id_producto'] ?? 0), 'cantidad' => (int) ($it['cantidad'] ?? 0)];
        }

        $cliente   = ($_POST['id_cliente'] ?? '') !== '' ? (int) $_POST['id_cliente'] : null;
        $metodo    = $_POST['metodo'] ?? '';
        $ref       = trim($_POST['referencia'] ?? '') ?: null;
        $descuento = max(0, round((float) ($_POST['descuento'] ?? 0), 2));

        $pdo->prepare('SET @items = ?')->execute([json_encode($items)]);
        llamar($pdo, 'CALL sp_registrar_venta(?, ?, ?, ?, ?, CAST(@items AS JSON), @id, @folio, @total)',
               [$_SESSION['usuario_id'], $cliente, $metodo, $ref, $descuento]);
        $out = $pdo->query('SELECT @id AS id, @folio AS folio, @total AS total')->fetch();

        flash('ok', "Venta {$out['folio']} registrada por " . dinero($out['total']) . '.');
        redirect('/modules/ventas_ver.php?id=' . (int) $out['id']);
    } catch (InvalidArgumentException $ex) {
        flash('error', $ex->getMessage());
    } catch (PDOException $ex) {
        flash('error', mensajeError($ex));
    }
    redirect('/modules/ventas_nueva.php');
}

$productos = $pdo->query(
    "SELECT id_producto, sku, nombre, precio_venta, stock FROM v_productos_venta
      WHERE activo = 1 AND stock > 0 ORDER BY nombre"
)->fetchAll();
$clientes = $pdo->query(
    "SELECT id_cliente, CONCAT(apellido, ', ', nombre) AS nombre FROM clientes WHERE activo = 1 ORDER BY apellido, nombre"
)->fetchAll();

$titulo = 'Nueva venta';
require __DIR__ . '/../includes/header.php';
?>
<h1 class="mb-4 text-2xl font-semibold">Nueva venta</h1>

<form method="post" id="formVenta" class="grid gap-6 lg:grid-cols-3">
    <?= csrfCampo() ?>
    <input type="hidden" name="items" id="items">

    <section class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-stone-200 lg:col-span-2">
        <div class="mb-4 flex flex-wrap items-end gap-3">
            <div class="min-w-[14rem] flex-1"><label class="<?= CLS_LABEL ?>">Producto</label>
                <input class="<?= CLS_INPUT ?> mb-2" id="buscar" placeholder="Filtrar por nombre o SKU">
                <select class="<?= CLS_INPUT ?>" id="producto" size="1"></select></div>
            <div class="w-24"><label class="<?= CLS_LABEL ?>">Cantidad</label>
                <input class="<?= CLS_INPUT ?>" type="number" id="cantidad" min="1" value="1"></div>
            <button type="button" id="agregar" class="<?= CLS_BTN ?>">Agregar</button>
        </div>
        <div id="aviso" class="mb-2 hidden rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800"></div>
        <table class="w-full text-sm">
            <thead class="text-left text-xs uppercase text-stone-500"><tr>
                <th class="pb-2">Producto</th><th class="pb-2 text-right">Precio</th><th class="pb-2 text-center">Cant.</th>
                <th class="pb-2 text-right">Subtotal</th><th></th></tr></thead>
            <tbody id="lineas" class="divide-y divide-stone-100"></tbody>
        </table>
        <p id="vacio" class="py-8 text-center text-sm text-stone-400">Aún no hay productos en la venta.</p>
    </section>

    <aside class="space-y-4">
        <section class="space-y-3 rounded-xl bg-white p-5 shadow-sm ring-1 ring-stone-200">
            <div><label class="<?= CLS_LABEL ?>">Cliente</label>
                <select class="<?= CLS_INPUT ?>" name="id_cliente"><option value="">Público general</option>
                <?php foreach ($clientes as $c): ?><option value="<?= (int) $c['id_cliente'] ?>"><?= e($c['nombre']) ?></option><?php endforeach; ?></select></div>
            <div><label class="<?= CLS_LABEL ?>">Método de pago</label>
                <select class="<?= CLS_INPUT ?>" name="metodo" id="metodo">
                    <option value="efectivo">Efectivo</option><option value="tarjeta">Tarjeta</option><option value="transferencia">Transferencia</option></select></div>
            <div id="refBox" class="hidden"><label class="<?= CLS_LABEL ?>">Referencia / autorización</label>
                <input class="<?= CLS_INPUT ?>" name="referencia" maxlength="50"></div>
            <div><label class="<?= CLS_LABEL ?>">Descuento ($)</label>
                <input class="<?= CLS_INPUT ?>" type="number" step="0.01" min="0" name="descuento" id="descuento" value="0"></div>
        </section>
        <section class="rounded-xl bg-white p-5 text-sm shadow-sm ring-1 ring-stone-200">
            <div class="flex justify-between"><span class="text-stone-500">Subtotal</span><span id="tSub">$0.00</span></div>
            <div class="flex justify-between"><span class="text-stone-500">Descuento</span><span id="tDes">−$0.00</span></div>
            <div class="flex justify-between"><span class="text-stone-500">IVA 16%</span><span id="tIva">$0.00</span></div>
            <div class="mt-2 flex justify-between border-t border-stone-200 pt-2 text-lg font-semibold text-brand-700"><span>Total</span><span id="tTot">$0.00</span></div>
            <button class="<?= CLS_BTN ?> mt-4 w-full" id="cobrar" disabled>Cobrar y registrar</button>
        </section>
    </aside>
</form>

<script>
const PRODUCTOS = <?= json_encode($productos, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
const carrito = {};   // id_producto -> cantidad
const $ = id => document.getElementById(id);
const money = n => '$' + n.toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
const porId = id => PRODUCTOS.find(p => p.id_producto == id);

function llenarSelect() {
    const f = $('buscar').value.toLowerCase();
    const sel = $('producto');
    sel.innerHTML = '';
    PRODUCTOS.filter(p => (p.nombre + ' ' + p.sku).toLowerCase().includes(f)).forEach(p => {
        const o = document.createElement('option');
        o.value = p.id_producto;
        o.textContent = `${p.nombre} — ${money(+p.precio_venta)} (stock ${p.stock})`;
        sel.appendChild(o);
    });
}

function aviso(msg) {
    const a = $('aviso');
    a.textContent = msg; a.classList.toggle('hidden', !msg);
}

function pintar() {
    const tb = $('lineas'); tb.innerHTML = '';
    let sub = 0;
    Object.entries(carrito).forEach(([id, cant]) => {
        const p = porId(id), s = cant * +p.precio_venta; sub += s;
        const tr = document.createElement('tr');
        const celda = (txt, cls) => { const td = document.createElement('td'); td.className = 'py-2 ' + (cls || ''); td.textContent = txt; tr.appendChild(td); return td; };
        celda(p.nombre);
        celda(money(+p.precio_venta), 'text-right');
        const tdC = celda('', 'text-center');
        [['−', -1], ['+', 1]].forEach(([t, d], i) => {
            const b = document.createElement('button'); b.type = 'button'; b.textContent = t;
            b.className = 'h-6 w-6 rounded border border-stone-300 hover:bg-stone-100';
            b.onclick = () => cambiar(id, d);
            if (i === 1) { const sp = document.createElement('span'); sp.className = 'mx-2'; sp.textContent = cant; tdC.appendChild(sp); }
            tdC.appendChild(b);
        });
        celda(money(s), 'text-right');
        const tdX = celda('', 'text-right');
        const x = document.createElement('button'); x.type = 'button'; x.textContent = 'Quitar';
        x.className = 'text-rose-600 hover:underline'; x.onclick = () => { delete carrito[id]; pintar(); };
        tdX.appendChild(x);
        tb.appendChild(tr);
    });
    const des = Math.min(Math.max(+$('descuento').value || 0, 0), sub);
    const iva = Math.round((sub - des) * 16) / 100;
    $('tSub').textContent = money(sub);
    $('tDes').textContent = '−' + money(des);
    $('tIva').textContent = money(iva);
    $('tTot').textContent = money(sub - des + iva);
    $('vacio').classList.toggle('hidden', sub > 0);
    $('cobrar').disabled = sub <= 0 || (sub - des + iva) <= 0;
}

function cambiar(id, d) {
    const p = porId(id), n = (carrito[id] || 0) + d;
    if (n <= 0) delete carrito[id];
    else if (n > p.stock) aviso(`Solo hay ${p.stock} en stock de "${p.nombre}".`);
    else { carrito[id] = n; aviso(''); }
    pintar();
}

$('agregar').onclick = () => {
    const id = $('producto').value, c = parseInt($('cantidad').value, 10);
    if (!id || !(c > 0)) return aviso('Elige un producto y una cantidad válida.');
    const p = porId(id), total = (carrito[id] || 0) + c;
    if (total > p.stock) return aviso(`Solo hay ${p.stock} en stock de "${p.nombre}".`);
    carrito[id] = total; aviso(''); $('cantidad').value = 1; pintar();
};
$('buscar').oninput = llenarSelect;
$('descuento').oninput = pintar;
$('metodo').onchange = () => $('refBox').classList.toggle('hidden', $('metodo').value === 'efectivo');
$('formVenta').onsubmit = () => {
    $('items').value = JSON.stringify(Object.entries(carrito).map(([id, c]) => ({ id_producto: +id, cantidad: c })));
    $('cobrar').disabled = true;   // evita doble envío
};
llenarSelect(); pintar();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
