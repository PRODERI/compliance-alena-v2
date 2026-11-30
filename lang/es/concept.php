<?php

// Textos del concepto de debida diligencia en PDF y de la página pública de verificación.
return [
    'title' => 'Concepto de :service',
    'confidential' => 'Documento confidencial',
    'code' => 'Código :code',
    'issued' => 'Emitido el :date',
    'valid_until' => 'Vigente hasta el :date',
    'undefined' => 'No definido',

    'data' => 'Datos de la verificación',
    'evaluated' => 'Persona o empresa evaluada',
    'document' => 'Documento',
    'person_type' => 'Tipo de persona',
    'client' => 'Cliente que solicita',
    'counterparty' => 'Relación con el cliente',
    'service' => 'Servicio',
    'requested_at' => 'Fecha de solicitud',
    'verified_at' => 'Fecha de verificación',
    'consult' => 'No. de consulta',

    'result' => 'Concepto emitido',
    'result_text' => 'identificado con :document :number, :text',
    'pep' => '¿Es PEP?',
    'pep_hint' => 'Persona Expuesta Políticamente (Decreto 830 de 2021)',
    'yes' => 'Sí',
    'no' => 'No',

    'scope' => 'Alcance de la verificación · fuentes consultadas a la fecha de verificación',
    'binding' => 'Vinculante',
    // Fuentes que se consultan en cada verificación (sin nombrar plataformas). "binding": lista vinculante para Colombia.
    'sources' => [
        ['name' => 'Listas vinculantes', 'binding' => true, 'detail' => 'Lista consolidada del Consejo de Seguridad de las Naciones Unidas (terrorismo y proliferación de armas).'],
        ['name' => 'Listas restrictivas', 'binding' => false, 'detail' => 'OFAC (Estados Unidos), Unión Europea y otras listas internacionales de control.'],
        ['name' => 'Personas Expuestas Políticamente', 'binding' => false, 'detail' => 'Listas PEP nacionales e internacionales, incluidos familiares y asociados cercanos.'],
        ['name' => 'Antecedentes', 'binding' => false, 'detail' => 'Judiciales (Policía Nacional), disciplinarios (Procuraduría) y fiscales (Contraloría).'],
        ['name' => 'Contratación con el Estado', 'binding' => false, 'detail' => 'Registros públicos de contratación estatal.'],
        ['name' => 'Información general y documentos', 'binding' => false, 'detail' => 'Documentos aportados por el cliente y registros mercantiles y tributarios.'],
        ['name' => 'Noticias reputacionales', 'binding' => false, 'detail' => 'Medios de comunicación y fuentes abiertas.'],
    ],

    'notes' => 'Observaciones del analista',
    'no_notes' => 'Sin observaciones adicionales.',
    'signer_role' => 'Oficial de Cumplimiento',
    // Firma electrónica (Decreto 2364 de 2012), no "digital": la firma digital exige certificado de una entidad acreditada.
    'signed_badge' => 'Firmado electrónicamente',
    'signed_on' => 'Fecha de firma',

    'verification' => 'Código de verificación',
    'verification_hint' => 'Escanee el código o ingrese en',

    'legal' => [
        'scope' => '<strong>Alcance.</strong> Este concepto refleja la información disponible en las fuentes consultadas en la fecha de verificación indicada. No constituye certificado de antecedentes ni garantiza conductas futuras de la persona o empresa evaluada. La decisión de vincular, mantener o terminar la relación con la contraparte corresponde al cliente, conforme a su propio sistema de autocontrol y gestión del riesgo LA/FT/FPADM.',
        'validity' => '<strong>Vigencia.</strong> :months meses desde su emisión (hasta el :date); después se debe solicitar una nueva verificación.',
        'confidential' => '<strong>Confidencialidad.</strong> Documento de uso exclusivo del cliente que solicitó la verificación; se prohíbe su divulgación o reproducción sin autorización de :company.',
        'data' => '<strong>Datos personales.</strong> Los datos personales contenidos en este documento se tratan conforme a la Ley 1581 de 2012, sus decretos reglamentarios y la política de tratamiento de datos de :company.',
        'signature' => '<strong>Firma.</strong> Firmado electrónicamente (Ley 527 de 1999 y Decreto 2364 de 2012). Verifique su autenticidad con el código de verificación.',
    ],
    'page' => 'Página {PAGE_NUM} de {PAGE_COUNT}',

    // Página pública /verificar.
    'verify' => [
        'title' => 'Verificar un concepto',
        'intro' => 'Escriba el código de verificación que aparece en el concepto para confirmar que fue emitido por :company y que no ha sido reemplazado.',
        'label' => 'Código de verificación',
        'placeholder' => 'Ej.: AC-7F3K-92QD',
        'submit' => 'Verificar',
        'valid' => 'Concepto válido',
        'valid_help' => 'Este concepto fue emitido por :company y está vigente hasta el :date.',
        'expired' => 'Concepto vencido',
        'expired_help' => 'Este concepto fue emitido por :company, pero su vigencia terminó el :date. Para usarlo de nuevo se debe solicitar una nueva verificación.',
        'valid_until' => 'Vigente hasta',
        'replaced' => 'Concepto reemplazado',
        'replaced_help' => 'Este código corresponde a un concepto que fue reemplazado por uno más reciente. Solicite el concepto actualizado a quien se lo entregó.',
        'missing' => 'Código no encontrado',
        'missing_help' => 'No existe un concepto con este código. Revise que lo haya escrito tal como aparece en el documento.',
        'request' => 'Solicitud',
        'issued' => 'Emitido el',
        'privacy' => 'Por protección de datos personales (Ley 1581 de 2012) el nombre y el documento se muestran parcialmente.',
        'another' => 'Verificar otro código',
    ],
];
