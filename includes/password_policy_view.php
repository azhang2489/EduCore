<?php
$passwordPolicyOptional = (bool) ($passwordPolicyOptional ?? false);
?>
<div class="password-policy" data-password-policy <?=$passwordPolicyOptional ? 'hidden' : ''?>>
    <small class="password-policy-title">Requisitos de contraseña:</small>
    <ul class="password-requirements" aria-live="polite" aria-relevant="text">
        <li data-password-rule="length" data-valid="false"><span>Al menos 10 caracteres</span><span data-password-rule-status>Falta</span></li>
        <li data-password-rule="lowercase" data-valid="false"><span>Una letra minúscula</span><span data-password-rule-status>Falta</span></li>
        <li data-password-rule="uppercase" data-valid="false"><span>Una letra mayúscula</span><span data-password-rule-status>Falta</span></li>
        <li data-password-rule="number" data-valid="false"><span>Un número</span><span data-password-rule-status>Falta</span></li>
        <li data-password-rule="symbol" data-valid="false"><span>Un símbolo</span><span data-password-rule-status>Falta</span></li>
    </ul>
</div>
