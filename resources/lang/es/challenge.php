<?php

declare(strict_types=1);

return [
    'errors' => [
        'challenge_required' => 'Esta acción necesita una verificación adicional.',
        'challenge_invalid' => 'La verificación no es válida. Vuelve a verificarte.',
        'challenge_expired' => 'La verificación ha caducado. Vuelve a verificarte.',
        'type_not_available' => 'Este método de verificación no está disponible para tu cuenta.',
        'captcha' => 'No se ha podido validar el captcha.',
        'not_pending' => 'Esta verificación ya no está activa. Empieza una nueva.',
        'pending_expired' => 'La verificación ha caducado. Empieza una nueva.',
        'too_many_attempts' => 'Demasiados intentos fallidos. Empieza una nueva verificación.',
        'wrong_password' => 'La contraseña no es correcta. Intentos restantes: :attempts_left.',
        'wrong_code' => 'El código no es correcto. Intentos restantes: :attempts_left.',
    ],
    'otp_mail' => [
        'subject' => 'Tu código de verificación: :code',
        'intro' => 'Usa este código para confirmar la acción que estás haciendo:',
        'expires' => 'El código caduca en :minutes minutos.',
        'ignore' => 'Si no lo has pedido tú, ignora este correo y cambia tu contraseña.',
    ],
];
