<?php
// Formulario reutilizable de producto. Espera: $p (array), $cats, $aromas, $artesanos, $errores
$campo = fn(string $k, $def = '') => e((string) ($p[$k] ?? $def));
?>
<form method="post" class="space-y-5 rounded-xl bg-white p-6 shadow-sm ring-1 ring-stone-200">
    <?= csrfCampo() ?>
    <input type="hidden" name="accion" value="guardar">
    <input type="hidden" name="id_producto" value="<?= (int) ($p['id_producto'] ?? 0) ?>">

    <?php if ($errores): ?>
    <ul class="list-disc rounded-lg bg-rose-50 px-8 py-3 text-sm text-rose-700">
        <?php foreach ($errores as $er): ?><li><?= e($er) ?></li><?php endforeach; ?>
    </ul>
    <?php endif; ?>

    <div class="grid gap-4 sm:grid-cols-3">
        <div><label class="<?= CLS_LABEL ?>">SKU *</label>
            <input class="<?= CLS_INPUT ?>" name="sku" maxlength="20" required value="<?= $campo('sku') ?>"></div>
        <div class="sm:col-span-2"><label class="<?= CLS_LABEL ?>">Nombre *</label>
            <input class="<?= CLS_INPUT ?>" name="nombre" maxlength="120" required value="<?= $campo('nombre') ?>"></div>
    </div>

    <div><label class="<?= CLS_LABEL ?>">Descripción</label>
        <textarea class="<?= CLS_INPUT ?>" name="descripcion" rows="2"><?= $campo('descripcion') ?></textarea></div>

    <div class="grid gap-4 sm:grid-cols-4">
        <div><label class="<?= CLS_LABEL ?>">Tipo *</label>
            <select class="<?= CLS_INPUT ?>" name="tipo" id="tipo" required>
                <?php foreach (['jabon' => 'Jabón', 'vela' => 'Vela', 'set' => 'Set'] as $k => $l): ?>
                <option value="<?= $k ?>" <?= ($p['tipo'] ?? '') === $k ? 'selected' : '' ?>><?= $l ?></option>
                <?php endforeach; ?></select></div>
        <div><label class="<?= CLS_LABEL ?>">Categoría *</label>
            <select class="<?= CLS_INPUT ?>" name="id_categoria" required>
                <?php foreach ($cats as $c): ?>
                <option value="<?= (int) $c['id_categoria'] ?>" <?= (int) ($p['id_categoria'] ?? 0) === (int) $c['id_categoria'] ? 'selected' : '' ?>><?= e($c['nombre']) ?></option>
                <?php endforeach; ?></select></div>
        <div><label class="<?= CLS_LABEL ?>">Aroma</label>
            <select class="<?= CLS_INPUT ?>" name="id_aroma">
                <option value="">Sin aroma</option>
                <?php foreach ($aromas as $a): ?>
                <option value="<?= (int) $a['id_aroma'] ?>" <?= (int) ($p['id_aroma'] ?? 0) === (int) $a['id_aroma'] ? 'selected' : '' ?>><?= e($a['nombre']) ?></option>
                <?php endforeach; ?></select></div>
        <div><label class="<?= CLS_LABEL ?>">Artesano *</label>
            <select class="<?= CLS_INPUT ?>" name="id_artesano" required>
                <?php foreach ($artesanos as $a): ?>
                <option value="<?= (int) $a['id_artesano'] ?>" <?= (int) ($p['id_artesano'] ?? 0) === (int) $a['id_artesano'] ? 'selected' : '' ?>><?= e($a['nombre']) ?></option>
                <?php endforeach; ?></select></div>
    </div>

    <div class="grid gap-4 sm:grid-cols-4">
        <div><label class="<?= CLS_LABEL ?>">Presentación *</label>
            <input class="<?= CLS_INPUT ?>" name="presentacion" maxlength="50" required value="<?= $campo('presentacion') ?>"></div>
        <div><label class="<?= CLS_LABEL ?>">Peso (g)</label>
            <input class="<?= CLS_INPUT ?>" type="number" min="1" name="peso_gramos" value="<?= $campo('peso_gramos') ?>"></div>
        <div><label class="<?= CLS_LABEL ?>">Duración (horas, solo velas)</label>
            <input class="<?= CLS_INPUT ?>" type="number" min="1" name="tiempo_quemado" id="tiempo" value="<?= $campo('tiempo_quemado') ?>"></div>
        <div class="flex items-end gap-2"><label class="flex items-center gap-2 text-sm">
            <input type="checkbox" name="es_vegano" value="1" <?= !empty($p['es_vegano']) ? 'checked' : '' ?>> Vegano</label></div>
    </div>

    <div><label class="<?= CLS_LABEL ?>">Ingredientes</label>
        <textarea class="<?= CLS_INPUT ?>" name="ingredientes" rows="2"><?= $campo('ingredientes') ?></textarea></div>

    <div class="grid gap-4 sm:grid-cols-4">
        <div><label class="<?= CLS_LABEL ?>">Costo de producción *</label>
            <input class="<?= CLS_INPUT ?>" type="number" step="0.01" min="0.01" name="costo_produccion" required value="<?= $campo('costo_produccion') ?>"></div>
        <div><label class="<?= CLS_LABEL ?>">Precio de venta *</label>
            <input class="<?= CLS_INPUT ?>" type="number" step="0.01" min="0.01" name="precio_venta" required value="<?= $campo('precio_venta') ?>"></div>
        <div><label class="<?= CLS_LABEL ?>">Stock</label>
            <input class="<?= CLS_INPUT ?>" type="number" min="0" name="stock" value="<?= $campo('stock', '0') ?>"></div>
        <div><label class="<?= CLS_LABEL ?>">Stock mínimo</label>
            <input class="<?= CLS_INPUT ?>" type="number" min="0" name="stock_minimo" value="<?= $campo('stock_minimo', '5') ?>"></div>
    </div>

    <div class="flex gap-3">
        <button class="<?= CLS_BTN ?>">Guardar</button>
        <a class="<?= CLS_BTN2 ?>" href="<?= e(url('/modules/productos.php')) ?>">Cancelar</a>
    </div>
</form>
