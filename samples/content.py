"""
Contenido de los documentos de ejemplo. TODO ES FICTICIO: la empresa, las personas,
los correos y las cifras. Los datos están pensados para poder hacer preguntas con
una respuesta exacta (días, montos, plazos), útiles para probar y medir el RAG.

Formato de cada bloque de una sección:
  ("p", "párrafo")
  ("ul", ["ítem", "ítem"])
  ("table", [["encabezado", ...], ["fila", ...], ...])
"""

EMPRESA = "Norvalle Industrial SpA"

DOCUMENTS = [
    # ─────────────────────────────── RECURSOS HUMANOS ───────────────────────────────
    {
        "resource": "Recursos Humanos",
        "type": "reglamento",
        "code": "RH-REG-001",
        "file": "RH-REG-001_Reglamento_Interno.pdf",
        "title": "Reglamento Interno de Orden, Higiene y Seguridad",
        "version": "3.0",
        "date": "marzo de 2026",
        "sections": [
            ("1. Objetivo y alcance", [
                ("p", "Este reglamento establece las obligaciones, prohibiciones y normas de convivencia que deben "
                      "cumplir todos los trabajadores de Norvalle Industrial SpA, tanto en las oficinas centrales "
                      "como en la planta de Valle Hondo. Rige desde su publicación y se entrega una copia a cada "
                      "trabajador al momento de su contratación."),
            ]),
            ("2. Jornada de trabajo", [
                ("p", "La jornada ordinaria es de 42 horas semanales, distribuidas de la siguiente forma para el "
                      "personal administrativo:"),
                ("ul", [
                    "Lunes a jueves: de 08:30 a 18:00 horas.",
                    "Viernes: de 08:30 a 17:30 horas.",
                    "Colación: 60 minutos diarios, no imputables a la jornada, entre las 13:00 y las 15:00 horas.",
                ]),
                ("p", "El personal de planta trabaja en sistema de turnos, regulado en el procedimiento OP-PRO-003."),
            ]),
            ("3. Asistencia y atrasos", [
                ("p", "El registro de asistencia se realiza con el control biométrico ubicado en cada acceso. Existe "
                      "una tolerancia de 10 minutos en el ingreso. Superada esa tolerancia, el tiempo se descuenta "
                      "de la remuneración."),
                ("p", "Tres atrasos en un mismo mes calendario dan lugar a una amonestación escrita con copia a la "
                      "carpeta personal. Las inasistencias deben justificarse dentro de las 48 horas siguientes, "
                      "presentando licencia médica u otro documento válido a Recursos Humanos."),
            ]),
            ("4. Horas extraordinarias", [
                ("p", "Las horas extraordinarias solo pueden realizarse con autorización previa y por escrito de la "
                      "jefatura directa, mediante el formulario RH-F-12. No pueden exceder de 2 horas por día y se "
                      "pagan con un recargo del 50% sobre el sueldo convenido para la jornada ordinaria."),
            ]),
            ("5. Obligaciones de los trabajadores", [
                ("ul", [
                    "Cumplir la jornada y las instrucciones de su jefatura relacionadas con el trabajo.",
                    "Usar los elementos de protección personal entregados por la empresa.",
                    "Informar de inmediato cualquier accidente o incidente a su supervisor.",
                    "Mantener la confidencialidad de la información de la empresa y de sus clientes.",
                    "Cuidar los equipos, herramientas y bienes que se le asignen.",
                ]),
            ]),
            ("6. Prohibiciones", [
                ("ul", [
                    "Presentarse a trabajar bajo la influencia del alcohol o de drogas.",
                    "Usar el teléfono celular mientras opera maquinaria o conduce vehículos de la empresa.",
                    "Fumar dentro de las instalaciones, salvo en las zonas habilitadas.",
                    "Retirar bienes de la empresa sin autorización escrita.",
                ]),
            ]),
            ("7. Sanciones", [
                ("p", "El incumplimiento de este reglamento puede sancionarse, según su gravedad, con:"),
                ("ul", [
                    "Amonestación verbal de la jefatura directa.",
                    "Amonestación escrita con copia a la Inspección del Trabajo.",
                    "Multa de hasta el 25% de la remuneración diaria del trabajador.",
                ]),
                ("p", "Las multas se destinan íntegramente al fondo de bienestar de los trabajadores."),
            ]),
            ("8. Denuncias de acoso y maltrato", [
                ("p", "Las denuncias de acoso laboral, acoso sexual o violencia en el trabajo se presentan por escrito "
                      "a Recursos Humanos o al correo denuncias@norvalle.test. La empresa adoptará medidas de "
                      "resguardo inmediatas y la investigación interna tendrá un plazo máximo de 30 días."),
            ]),
        ],
    },
    {
        "resource": "Recursos Humanos",
        "type": "politica",
        "code": "RH-POL-002",
        "file": "RH-POL-002_Politica_Vacaciones_Permisos_Beneficios.pdf",
        "title": "Política de Vacaciones, Permisos y Beneficios",
        "version": "2.1",
        "date": "enero de 2026",
        "sections": [
            ("1. Vacaciones", [
                ("p", "Todo trabajador con más de un año de antigüedad tiene derecho a 15 días hábiles de feriado anual "
                      "con remuneración íntegra. Desde los 10 años de trabajo, sumando empleadores anteriores, se "
                      "agrega un día adicional por cada 3 nuevos años trabajados (feriado progresivo)."),
                ("p", "Las vacaciones se solicitan en el portal de personas con al menos 15 días de anticipación y "
                      "deben ser aprobadas por la jefatura directa. Pueden fraccionarse, pero una de las fracciones "
                      "debe ser de al menos 10 días hábiles continuos. No se pueden acumular más de 2 períodos."),
            ]),
            ("2. Permisos con goce de remuneración", [
                ("table", [
                    ["Motivo", "Días", "Observación"],
                    ["Matrimonio o acuerdo de unión civil", "5 días hábiles", "Dentro de los 30 días siguientes"],
                    ["Nacimiento de un hijo (padre)", "5 días", "Continuos o distribuidos en el primer mes"],
                    ["Fallecimiento de hijo o cónyuge", "10 días corridos", ""],
                    ["Fallecimiento de padre o madre", "4 días hábiles", ""],
                    ["Día de cumpleaños", "1 día", "Beneficio de la empresa; se usa en el mes del cumpleaños"],
                    ["Mudanza", "1 día", "Una vez al año"],
                ]),
                ("p", "Además, cada trabajador dispone de 2 medios días administrativos por semestre, que no son "
                      "acumulables y se coordinan con la jefatura con 48 horas de anticipación."),
            ]),
            ("3. Beneficios", [
                ("ul", [
                    "Aguinaldo de Fiestas Patrias: $80.000, pagado con la remuneración de septiembre.",
                    "Aguinaldo de Navidad: $100.000, pagado con la remuneración de diciembre.",
                    "Seguro complementario de salud: la empresa paga el 70% de la prima y el trabajador el 30%.",
                    "Bono escolar: $60.000 por cada hijo que estudie, hasta los 24 años, pagado en marzo.",
                    "Sala cuna: según la ley, para trabajadoras con hijos menores de 2 años.",
                ]),
            ]),
            ("4. Teletrabajo", [
                ("p", "Los cargos administrativos elegibles pueden trabajar a distancia hasta 2 días por semana, "
                      "previo acuerdo firmado con la jefatura. El personal de planta y de bodega no es elegible. "
                      "La empresa entrega un bono de conectividad de $15.000 mensuales a quienes tengan el acuerdo "
                      "vigente."),
            ]),
        ],
    },
    # ─────────────────────────────── OPERACIONES ───────────────────────────────
    {
        "resource": "Operaciones",
        "type": "procedimiento",
        "code": "OP-PRO-003",
        "file": "OP-PRO-003_Procedimiento_Turnos_y_Relevo.pdf",
        "title": "Procedimiento de Turnos y Relevo en Planta",
        "version": "1.4",
        "date": "junio de 2026",
        "sections": [
            ("1. Objetivo", [
                ("p", "Asegurar la continuidad de la operación de la planta Valle Hondo y una entrega de turno "
                      "ordenada, sin pérdida de información sobre el estado de los equipos."),
            ]),
            ("2. Sistema de turnos", [
                ("p", "La planta opera en sistema 7x7: siete días de trabajo seguidos de siete días de descanso. "
                      "Cada día tiene dos turnos de 12 horas:"),
                ("ul", [
                    "Turno A (día): de 08:00 a 20:00 horas.",
                    "Turno B (noche): de 20:00 a 08:00 horas.",
                ]),
                ("p", "Entre dos turnos trabajados debe existir un descanso mínimo de 12 horas. Está prohibido doblar "
                      "turno, es decir, trabajar más de 12 horas continuas, salvo emergencia autorizada por el jefe "
                      "de planta."),
            ]),
            ("3. Relevo", [
                ("p", "El relevo se realiza en la sala de control, con 15 minutos de traslape entre el turno saliente "
                      "y el entrante. El supervisor saliente entrega en persona y registra en la bitácora de turno:"),
                ("ul", [
                    "Equipos detenidos y motivo de la detención.",
                    "Órdenes de trabajo abiertas y su avance.",
                    "Incidentes de seguridad ocurridos durante el turno.",
                    "Bloqueos (LOTO) que siguen instalados.",
                    "Niveles de stock de insumos críticos.",
                ]),
                ("p", "La bitácora se firma por ambos supervisores. Sin bitácora firmada el turno saliente no puede "
                      "retirarse."),
            ]),
            ("4. Cambios de turno y ausencias", [
                ("p", "Los cambios de turno entre trabajadores se solicitan al supervisor con al menos 48 horas de "
                      "anticipación, con un máximo de 2 cambios por mes por trabajador."),
                ("p", "Si un trabajador no puede asistir, debe avisar a su supervisor al menos 2 horas antes del "
                      "inicio del turno, por teléfono al anexo 240 o al supervisor de turno. El supervisor activará "
                      "la lista de reemplazos."),
            ]),
        ],
    },
    {
        "resource": "Operaciones",
        "type": "procedimiento",
        "code": "OP-MAN-004",
        "file": "OP-MAN-004_Manual_Mantencion_Compresor_CX-200.pdf",
        "title": "Manual de Mantención del Compresor de Aire CX-200",
        "version": "2.0",
        "date": "febrero de 2026",
        "sections": [
            ("1. Descripción del equipo", [
                ("p", "El compresor de tornillo CX-200 abastece de aire comprimido a la línea de envasado. Opera a una "
                      "presión de trabajo de 7,5 bar y su temperatura de descarga normal está entre 80 y 95 °C. Si la "
                      "temperatura supera los 105 °C el equipo se detiene automáticamente."),
            ]),
            ("2. Plan de mantención preventiva", [
                ("table", [
                    ["Frecuencia", "Actividad", "Responsable"],
                    ["Diaria", "Inspección visual, revisión de fugas y lectura de presión", "Operador de turno"],
                    ["Semanal", "Purga del estanque de condensado", "Operador de turno"],
                    ["Cada 500 horas", "Cambio del filtro de aire", "Mecánico"],
                    ["Cada 2.000 horas", "Cambio de aceite (12 litros ISO VG 46) y filtro de aceite", "Mecánico"],
                    ["Cada 4.000 horas", "Cambio del separador aire-aceite", "Mecánico"],
                    ["Anual", "Prueba de la válvula de seguridad", "Proveedor certificado"],
                ]),
                ("p", "Toda intervención se registra como orden de trabajo (OT) en el sistema de mantención, "
                      "indicando horómetro, repuestos usados y tiempo de detención."),
            ]),
            ("3. Códigos de falla", [
                ("table", [
                    ["Código", "Significado", "Acción"],
                    ["F01", "Temperatura de descarga alta", "Revisar nivel de aceite y limpiar el enfriador"],
                    ["F02", "Presión baja en la línea", "Buscar fugas y revisar la válvula de admisión"],
                    ["F03", "Sobrecarga del motor", "Revisar tensión eléctrica; llamar a electricista"],
                    ["F04", "Filtro de aire obstruido", "Cambiar el filtro de aire"],
                    ["F05", "Falla del sensor de presión", "Cambiar el sensor; no operar en modo manual"],
                ]),
            ]),
            ("4. Seguridad", [
                ("p", "Antes de cualquier intervención el equipo debe quedar bloqueado según el procedimiento "
                      "SS-PRO-005 y el estanque despresurizado. Se debe esperar al menos 10 minutos después de la "
                      "detención para que el aceite se enfríe."),
            ]),
        ],
    },
    # ─────────────────────────────── SEGURIDAD Y SALUD ───────────────────────────────
    {
        "resource": "Seguridad y Salud",
        "type": "procedimiento",
        "code": "SS-PRO-005",
        "file": "SS-PRO-005_Procedimiento_Bloqueo_y_Etiquetado.pdf",
        "title": "Procedimiento de Bloqueo y Etiquetado de Energías (LOTO)",
        "version": "4.2",
        "date": "abril de 2026",
        "sections": [
            ("1. Objetivo", [
                ("p", "Evitar la puesta en marcha inesperada de equipos o la liberación de energía (eléctrica, "
                      "neumática, hidráulica o mecánica) mientras se realizan trabajos de mantención, limpieza o "
                      "reparación."),
            ]),
            ("2. Elementos", [
                ("ul", [
                    "Candado personal de color rojo, con una sola llave, entregado a cada trabajador autorizado.",
                    "Tarjeta de bloqueo con nombre, fecha, hora y motivo del trabajo.",
                    "Pinza multibloqueo cuando más de una persona trabaja en el mismo equipo.",
                    "Caja de bloqueo grupal para trabajos con más de 5 personas.",
                ]),
            ]),
            ("3. Pasos del bloqueo", [
                ("ul", [
                    "Paso 1: avisar al supervisor y a los operadores del área.",
                    "Paso 2: detener el equipo con su control normal.",
                    "Paso 3: aislar todas las fuentes de energía (interruptores, válvulas).",
                    "Paso 4: instalar el candado personal y la tarjeta en cada punto de aislamiento.",
                    "Paso 5: liberar la energía residual (despresurizar, descargar, bloquear partes móviles).",
                    "Paso 6: verificar energía cero intentando partir el equipo y midiendo.",
                    "Paso 7: realizar el trabajo.",
                    "Paso 8: retirar herramientas y personas, y luego retirar el propio candado.",
                ]),
                ("p", "Cada trabajador que interviene instala su propio candado. Nadie puede trabajar protegido por "
                      "el candado de otra persona."),
            ]),
            ("4. Retiro de un candado olvidado", [
                ("p", "Un candado solo puede ser retirado por quien lo instaló. Si esa persona no está en la planta, "
                      "el retiro requiere la autorización escrita del jefe de turno y del prevencionista de riesgos, "
                      "después de confirmar que el trabajador no está en el equipo y de intentar contactarlo por "
                      "teléfono. El retiro se registra en el formulario SS-F-07."),
            ]),
            ("5. Incumplimientos", [
                ("p", "Intervenir un equipo sin bloqueo o retirar el candado de otra persona se considera falta "
                      "grave y se sanciona según el Reglamento Interno RH-REG-001."),
            ]),
        ],
    },
    {
        "resource": "Seguridad y Salud",
        "type": "procedimiento",
        "code": "SS-PLN-006",
        "file": "SS-PLN-006_Plan_de_Emergencia_y_Evacuacion.pdf",
        "title": "Plan de Emergencia y Evacuación",
        "version": "3.1",
        "date": "mayo de 2026",
        "sections": [
            ("1. Señales de alarma", [
                ("ul", [
                    "Sirena intermitente: alerta. Detener el trabajo y prepararse para evacuar.",
                    "Sirena continua: evacuación inmediata hacia la zona de seguridad asignada.",
                    "Tres toques cortos: fin de la emergencia.",
                ]),
            ]),
            ("2. Zonas de seguridad", [
                ("table", [
                    ["Zona", "Ubicación", "Áreas que evacúan hacia ella"],
                    ["ZS-1", "Estacionamiento norte", "Oficinas centrales y casino"],
                    ["ZS-2", "Cancha deportiva", "Planta de envasado y bodega"],
                    ["ZS-3", "Acceso sur, junto a portería", "Taller de mantención y sala de compresores"],
                ]),
            ]),
            ("3. Roles", [
                ("p", "Cada área tiene un líder de evacuación, identificado con chaleco naranja, que guía al grupo "
                      "y realiza el conteo de personas en la zona de seguridad. El conteo debe estar completo dentro "
                      "de los 10 minutos siguientes a la alarma y se informa al jefe de emergencia por radio."),
                ("p", "La brigada de emergencia está formada por 12 trabajadores capacitados en uso de extintores y "
                      "primeros auxilios."),
            ]),
            ("4. Teléfonos de emergencia", [
                ("ul", [
                    "Emergencia interna: anexo 111.",
                    "Ambulancia (SAMU): 131.",
                    "Bomberos: 132.",
                    "Carabineros: 133.",
                ]),
            ]),
            ("5. Mantención y simulacros", [
                ("p", "Los extintores se revisan mensualmente por el área de prevención y se recargan una vez al año. "
                      "Se realizan 2 simulacros de evacuación al año, en abril y en octubre. Los resultados y "
                      "tiempos de evacuación se informan al comité paritario."),
            ]),
        ],
    },
    # ─────────────────────────────── FINANZAS ───────────────────────────────
    {
        "resource": "Finanzas",
        "type": "politica",
        "code": "FI-POL-007",
        "file": "FI-POL-007_Politica_Rendicion_de_Gastos.pdf",
        "title": "Política de Viáticos y Rendición de Gastos",
        "version": "2.0",
        "date": "enero de 2026",
        "sections": [
            ("1. Viáticos", [
                ("table", [
                    ["Concepto", "Monto"],
                    ["Viático diario (alimentación) en Chile", "$35.000"],
                    ["Alojamiento en regiones (tope por noche)", "$70.000"],
                    ["Alojamiento en Santiago (tope por noche)", "$90.000"],
                    ["Uso de vehículo propio (por kilómetro)", "$220"],
                ]),
                ("p", "Los viajes al extranjero se autorizan caso a caso por la Gerencia de Finanzas."),
            ]),
            ("2. Rendición", [
                ("p", "Todo gasto se rinde en el sistema de rendiciones dentro de los 5 días hábiles siguientes al "
                      "regreso del viaje o a la fecha del gasto. Cada gasto debe tener boleta o factura; las facturas "
                      "deben emitirse a nombre de Norvalle Industrial SpA. Los gastos sin respaldo no se reembolsan."),
            ]),
            ("3. Gastos no reembolsables", [
                ("ul", [
                    "Bebidas alcohólicas.",
                    "Multas de tránsito y estacionamiento.",
                    "Consumos del minibar y servicios de entretenimiento.",
                    "Gastos de acompañantes.",
                ]),
            ]),
            ("4. Niveles de aprobación", [
                ("table", [
                    ["Monto de la rendición", "Aprueba"],
                    ["Hasta $200.000", "Jefatura directa"],
                    ["Más de $200.000 y hasta $1.000.000", "Gerente del área"],
                    ["Más de $1.000.000", "Gerente de Finanzas"],
                ]),
                ("p", "Los reembolsos aprobados se pagan por transferencia los días 15 y 30 de cada mes."),
            ]),
            ("5. Fondos por rendir", [
                ("p", "Se pueden solicitar fondos por rendir de hasta $500.000 para viajes o compras menores. No se "
                      "entrega un nuevo fondo mientras el trabajador tenga uno anterior sin rendir."),
            ]),
        ],
    },
    {
        "resource": "Finanzas",
        "type": "informe",
        "code": "FI-INF-008",
        "file": "FI-INF-008_Informe_Presupuesto_Q3_2026.pdf",
        "title": "Informe de Ejecución Presupuestaria - Tercer Trimestre 2026",
        "version": "1.0",
        "date": "octubre de 2026",
        "sections": [
            ("1. Resumen", [
                ("p", "Durante el tercer trimestre de 2026 (julio a septiembre) la empresa ejecutó $1.287 millones "
                      "frente a un presupuesto de $1.250 millones, es decir, una sobre-ejecución de 3,0%. La "
                      "desviación se explica principalmente por la reparación no programada de la correa "
                      "transportadora CT-7 en la planta Valle Hondo."),
            ]),
            ("2. Ejecución por área (millones de pesos)", [
                ("table", [
                    ["Área", "Presupuesto", "Real", "Variación"],
                    ["Operaciones", "620", "672", "+8,4%"],
                    ["Recursos Humanos", "210", "189", "-10,0%"],
                    ["Seguridad y Salud", "95", "98", "+3,2%"],
                    ["Finanzas y Administración", "180", "176", "-2,2%"],
                    ["Comercial", "145", "152", "+4,8%"],
                    ["Total", "1.250", "1.287", "+3,0%"],
                ]),
            ]),
            ("3. Comentarios por área", [
                ("p", "Operaciones: la reparación de la correa CT-7 costó $41 millones y no estaba presupuestada. "
                      "Sin ella, el área habría ejecutado 1,8% sobre lo presupuestado."),
                ("p", "Recursos Humanos: la sub-ejecución se debe a que el programa de capacitación en liderazgo se "
                      "postergó para el cuarto trimestre."),
                ("p", "Comercial: el aumento corresponde a la participación en la feria industrial de agosto."),
            ]),
            ("4. Acciones para el cuarto trimestre", [
                ("ul", [
                    "Congelar compras no críticas de Operaciones hasta diciembre.",
                    "Ejecutar el programa de capacitación postergado, con un presupuesto de $18 millones.",
                    "Incluir en el presupuesto 2027 un fondo de contingencia de $60 millones para mantenciones "
                    "no programadas.",
                ]),
            ]),
        ],
    },
    # ─────────────────────────────── GENERAL ───────────────────────────────
    {
        "resource": "General",
        "type": "politica",
        "code": "GE-COD-009",
        "file": "GE-COD-009_Codigo_de_Conducta_y_Etica.pdf",
        "title": "Código de Conducta y Ética",
        "version": "1.2",
        "date": "agosto de 2026",
        "sections": [
            ("1. Nuestros valores", [
                ("ul", [
                    "Seguridad primero: ningún trabajo es tan urgente como para hacerlo de forma insegura.",
                    "Integridad: actuamos con honestidad aunque nadie nos esté mirando.",
                    "Respeto: tratamos a todas las personas con dignidad, sin discriminación.",
                    "Excelencia: buscamos mejorar continuamente lo que hacemos.",
                ]),
            ]),
            ("2. Conflictos de interés", [
                ("p", "Existe un conflicto de interés cuando un interés personal, familiar o económico puede afectar "
                      "una decisión tomada en nombre de la empresa. Todo trabajador debe declarar un posible "
                      "conflicto de interés a su jefatura y al Comité de Ética dentro de los 10 días hábiles "
                      "siguientes a conocerlo, usando el formulario GE-F-03."),
            ]),
            ("3. Regalos e invitaciones", [
                ("p", "Se pueden aceptar regalos de proveedores o clientes solo si su valor no supera los $30.000 y no "
                      "se reciben durante un proceso de compra o licitación. Los regalos de mayor valor deben "
                      "rechazarse o entregarse al Comité de Ética. Nunca se aceptan regalos en dinero."),
            ]),
            ("4. Información y recursos", [
                ("p", "La información interna es confidencial y no puede compartirse fuera de la empresa sin "
                      "autorización. Los equipos computacionales y el correo corporativo son herramientas de "
                      "trabajo; la empresa puede revisar su uso conforme a la ley."),
            ]),
            ("5. Canal de denuncias", [
                ("p", "Cualquier persona puede denunciar una conducta contraria a este código, incluso de forma "
                      "anónima, en el canal de denuncias (etica@norvalle.test). El Comité de Ética responde dentro "
                      "de 15 días hábiles. Está prohibida cualquier represalia contra quien denuncie de buena fe."),
            ]),
        ],
    },
]
