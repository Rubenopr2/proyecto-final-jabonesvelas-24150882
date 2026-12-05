<?php
require_once __DIR__ . '/../includes/auth.php';
requiereRol('admin');

$pdo = pdoActual();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerificar();
    try {
        $crudo = json_decode($_POST['items'] ?? '[]', true);
        if (!is_array($crudo) || !$crudo) {
            throw new InvalidArgumentException('Agrega al menos un insumo a la compra.');
        }
        $items = [];
        foreach ($crudo as $it) {
            $items[] = ['id_insumo' => (int) ($it['id_insumo'] ?? 0), 'cantidad' => round((float) ($it['cantidad'] ?? 0), 2)];
        }
        $pdo->prepare('SET @items = ?')->execute([json_encode($items)]);
        llamar($pdo, 'CALL sp_registrar_compra(?, ?, CAST(@items AS JSON), @id, @folio, @total)',
               [(int) ($_POST['id_proveedor'] ?? 0), $_SESSION['usuario_id']]);
        $out = $pdo->query('SELECT @id AS id, @folio AS folio, @total AS total')->fetch();
        flash('ok', "Compra {$out['folio']} registrada por " . dinero($out['total']) . ' (pendiente de recibir).');
        redirect('/modules/compras.php?ver=' . (int) $out['id']);
    } catch (InvalidArgumentException $ex) {
        flash('error', $ex->getMessage());
    } catch (PDOException $ex) {
        flash('error', mensajeError($ex));
    }
    redirect('/modules/compras_nueva.php');
}

$proveedores = $pdo->query('SELECT id_proveedor, nombre FROM proveedores WHERE activo = 1 ORDER BY nombre')->fetchAll();
$insumos     = $pdo->query('SELECT id_insumo, id_proveedor, nombre, unidad_medida, costo_unitario FROM insumos WHERE activo = 1 ORDER BY nombre')->fetchAll();

$titulo = 'Nueva compra';
require __DIR__ . '/../includes/header.php';
?>
<h1 class="mb-4 text-2xl font-semibold">Nueva compra de insumos</h1>
<form method="post" id="formCompra" class="grid gap-6 lg:grid-cols-3">
    <?= csrfCampo() ?><input type="hidden" name="items" id="items">
    <section class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-stone-200 lg:col-span-2">
        <div class="mb-4 flex flex-wrap items-end gap-3">
            <div class="min-w-[12rem] flex-1"><label class="<?= CLS_LABEL ?>">Proveedor</label>
                <select class="<?= CLS_INPUT ?>" name="id_proveedor" id="proveedor" required>
                    <?php foreach ($proveedores as $p): ?><option value="<?= (int) $p['id_proveedor'] ?>"><?= e($p['nombre']) ?></option><?php endforeach; ?></select></div>
            <div class="min-w-[12rem] flex-1"><label class="<?= CLS_LABEL ?>">Insumo (solo los que surte)</label>
                <select class="<?= CLS_INPUT ?>" id="insumo"></select></div>
            <div class="w-28"><label class="<?= CLS_LABEL ?>">Cantidad</label>
                <input class="<?= CLS_INPUT ?>" type="number" step="0.01" min="0.01" id="cantidad" value="1"></div>
            <button type="button" id="agregar" class="<?= CLS_BTN ?>">Agregar</button>
        </div>
        <table class="w-full text-sm">
            <thead class="text-left text-xs uppercase text-stone-500"><tr><th class="pb-2">Insumo</th><th class="pb-2 text-right">Costo</th><th class="pb-2 text-right">Cant.</th><th class="pb-2 text-right">Subtotal</th><th></th></tr></thead>
            <tbody id="lineas" class="divide-y divide-stone-100"></tbody>
        </table>
        <p id="vacio" class="py-8 text-center text-sm text-stone-400">Aún no hay insumos en la compra.</p>
    </section>
    <aside class="rounded-xl bg-white p-5 text-sm shadow-sm ring-1 ring-stone-200">
        <div class="flex justify-between"><span class="text-stone-500">Subtotal</span><span id="tSub">$0.00</span></div>
        <div class="flex justify-between"><span class="text-stone-500">IVA 16%</span><span id="tIva">$0.00</span></div>
        <div class="mt-2 flex justify-between border-t border-stone-200 pt-2 text-lg font-semibold text-brand-700"><span>Total</span><span id="tTot">$0.00</span></div>
        <button class="<?= CLS_BTN ?> mt-4 w-full" id="guardar" disabled>Registrar compra</button>
        <p class="mt-2 text-xs text-stone-400">Queda pendiente; el stock sube cuando la marques como recibida.</p>
    </aside>
</form>
<script>
const INSUMOS = <?= json_encode($insumos, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
let carrito = {};
const $ = id => document.getElementById(id);
const money = n => '$' + n.toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
const porId = id => INSUMOS.find(i => i.id_insumo == id);

function llenar() {
    const sel = $('insumo'); sel.innerHTML = '';
    INSUMOS.filter(i => i.id_proveedor == $('proveedor').value).forEach(i => {
        const o = document.createElement('option'); o.value = i.id_insumo;
        o.textContent = `${i.nombre} (${i.unidad_medida}) — ${money(+i.costo_unitario)}`; sel.appendChild(o);
    });
}
function pintar() {
    const tb = $('lineas'); tb.innerHTML = ''; let sub = 0;
    Object.entries(carrito).forEach(([id, cant]) => {
        const i = porId(id), s = cant * +i.costo_unitario; sub += s;
        const tr = document.createElement('tr');
        const td = (t, c) => { const x = document.createElement('td'); x.className = 'py-2 ' + (c || ''); x.textContent = t; tr.appendChild(x); return x; };
        td(i.nombre); td(money(+i.costo_unitario), 'text-right'); td(`${cant} ${i.unidad_medida}`, 'text-right'); td(money(s), 'text-right');
        const b = document.createElement('button'); b.type = 'button'; b.textContent = 'Quitar'; b.className = 'text-rose-600 hover:underline';
        b.onclick = () => { delete carrito[id]; pintar(); }; td('', 'text-right').appendChild(b);
        tb.appendChild(tr);
    });
    const iva = Math.round(sub * 16) / 100;
    $('tSub').textContent = money(sub); $('tIva').textContent = money(iva); $('tTot').textContent = money(sub + iva);
    $('vacio').classList.toggle('hidden', sub > 0); $('guardar').disabled = sub <= 0;
}
$('proveedor').onchange = () => { carrito = {}; llenar(); pintar(); };   // cada compra es de un solo proveedor
$('agregar').onclick = () => {
    const id = $('insumo').value, c = parseFloat($('cantidad').value);
    if (!id || !(c > 0)) return;
    carrito[id] = Math.round(((carrito[id] || 0) + c) * 100) / 100; pintar();
};
$('formCompra').onsubmit = () => {
    $('items').value = JSON.stringify(Object.entries(carrito).map(([id, c]) => ({ id_insumo: +id, cantidad: c })));
    $('guardar').disabled = true;
};
llenar(); pintar();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
