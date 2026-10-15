<?php
declare(strict_types=1);

/** No leer credenciales en esta etapa. SMTP requiere una autorización e implementación posterior. */
function contacto_mail_config(): array
{
    if ((getenv('CONTACT_MAIL_TRANSPORT') ?: 'simulated') !== 'simulated') {
        throw new RuntimeException('Transporte no autorizado.');
    }
    return ['transport' => 'simulated', 'from' => 'libalalcaldiamunicipal@gmail.com',
        'to' => 'libalalcaldiamunicipal@gmail.com'];
}
