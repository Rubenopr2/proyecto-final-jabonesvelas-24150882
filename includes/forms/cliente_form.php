<?php // Espera: $c (array), $municipios, $errores
$campo = fn(string $k) => e((string) ($c[$k] ?? ''));
?>
<form method="post" class="max-w-2xl space-y-5 rounded-xl bg-white p-6 shadow-sm ring-1 ring-stone-200">
    <?= csrfCampo() ?>
    <input type="hidden" name="accion" value="guardar">
    <input type="hidden" name="id_cliente" value="<?= (int) ($c['id_cliente'] ?? 0) ?>">
    <?php if ($errores): ?>
    <ul class="list-disc rounded-lg bg-rose-50 px-8 py-3 text-sm text-rose-700">
        <?php foreach ($errores as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul>
    <?php endif; ?>
    <div class="grid gap-4 sm:grid-cols-2">
        <div><label class="<?= CLS_LABEL ?>">Nombre *</label><input class="<?= CLS_INPUT ?>" name="nombre" maxlength="60" required value="<?= $campo('nombre') ?>"></div>
        <div><label class="<?= CLS_LABEL ?>">Apellido *</label><input class="<?= CLS_INPUT ?>" name="apellido" maxlength="60" required value="<?= $campo('apellido') ?>"></div>
        <div><label class="<?= CLS_LABEL ?>">Correo</label><input class="<?= CLS_INPUT ?>" type="email" name="email" maxlength="100" value="<?= $campo('email') ?>"></div>
        <div><label class="<?= CLS_LABEL ?>">Teléfono (10 dígitos)</label><input class="<?= CLS_INPUT ?>" name="telefono" pattern="[0-9]{10}" maxlength="10" value="<?= $campo('telefono') ?>"></div>
        <div class="sm:col-span-2"><label class="<?= CLS_LABEL ?>">Municipio</label>
            <select class="<?= CLS_INPUT ?>" name="id_municipio"><option value="">No registrado</option>
            <?php foreach ($municipios as $m): ?>
                <option value="<?= (int) $m['id_municipio'] ?>" <?= (int) ($c['id_municipio'] ?? 0) === (int) $m['id_municipio'] ? 'selected' : '' ?>><?= e($m['nombre']) ?></option>
            <?php endforeach; ?></select></div>
    </div>
    <div class="flex gap-3">
        <button class="<?= CLS_BTN ?>">Guardar</button>
        <a class="<?= CLS_BTN2 ?>" href="<?= e(url('/modules/clientes.php')) ?>">Cancelar</a>
    </div>
</form>
