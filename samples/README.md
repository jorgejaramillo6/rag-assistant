# Documentos de ejemplo

PDFs de **Norvalle Industrial SpA**, una empresa **ficticia**: nombres, correos y cifras son
inventados. Sirven para probar la plataforma y para escribir preguntas del golden set con
respuesta exacta.

| Recurso | Documento | Tipo |
|---|---|---|
| Recursos Humanos | `RH-REG-001` Reglamento interno | reglamento |
| Recursos Humanos | `RH-POL-002` Política de vacaciones, permisos y beneficios | política |
| Operaciones | `OP-PRO-003` Procedimiento de turnos y relevo | procedimiento |
| Operaciones | `OP-MAN-004` Manual de mantención del compresor CX-200 | procedimiento |
| Seguridad y Salud | `SS-PRO-005` Bloqueo y etiquetado (LOTO) | procedimiento |
| Seguridad y Salud | `SS-PLN-006` Plan de emergencia y evacuación | procedimiento |
| Finanzas | `FI-POL-007` Viáticos y rendición de gastos | política |
| Finanzas | `FI-INF-008` Informe presupuestario Q3 2026 | informe |
| General | `GE-COD-009` Código de conducta y ética | política |

Cada carpeta de `pdf/` corresponde a un recurso del `DemoSeeder`: sube cada PDF a su recurso.

## Regenerarlos

El contenido está en `content.py`. Se generan en un contenedor desechable con la imagen
del servicio `ml` (no instala nada en tu equipo). Desde la raíz del repo, en WSL:

```bash
docker compose run --rm --no-deps -T --user "$(id -u):$(id -g)" -e HOME=/tmp -e PYTHONPATH=/tmp/pylib \
  -v "$PWD/samples:/samples" -w /samples --entrypoint sh ml \
  -c "pip install -q --target /tmp/pylib fpdf2 && python generate.py --check"
```

`--check` extrae el texto con pypdf, igual que el servicio `ml`, para confirmar que se lee.

## Preguntas para probar

| Pregunta | Respuesta esperada | Fuente |
|---|---|---|
| ¿Cuántos atrasos al mes generan una amonestación escrita? | 3 atrasos en un mes | RH-REG-001 |
| ¿Cuál es el tope de horas extra por día? | 2 horas, con recargo del 50% | RH-REG-001 |
| ¿Cuántos días de permiso tengo si me caso? | 5 días hábiles | RH-POL-002 |
| ¿Cuánto es el bono escolar? | $60.000 por hijo | RH-POL-002 |
| ¿Con cuánta anticipación aviso que no llego al turno? | 2 horas antes | OP-PRO-003 |
| ¿Cada cuántas horas se cambia el aceite del compresor? | Cada 2.000 horas, 12 litros ISO VG 46 | OP-MAN-004 |
| ¿Qué significa el código F04? | Filtro de aire obstruido | OP-MAN-004 |
| ¿Quién puede retirar un candado de bloqueo? | Solo quien lo instaló (o con autorización del jefe de turno y el prevencionista) | SS-PRO-005 |
| ¿A qué zona evacúa la bodega? | ZS-2, cancha deportiva | SS-PLN-006 |
| ¿Cuál es el tope de alojamiento en Santiago? | $90.000 por noche | FI-POL-007 |
| ¿Quién aprueba una rendición de $500.000? | El gerente del área | FI-POL-007 |
| ¿Por qué Operaciones se pasó del presupuesto en el Q3? | Reparación de la correa CT-7 ($41 millones) | FI-INF-008 |
| ¿Puedo aceptar un regalo de $50.000 de un proveedor? | No, el tope es $30.000 | GE-COD-009 |

### Pruebas de permisos (con los usuarios del `DemoSeeder`)

- `rrhh@portal.test` pregunta "¿quién aprueba una rendición de $500.000?": **no debe** responder,
  porque Analista RRHH no tiene acceso a Finanzas.
- `colaborador@portal.test` solo ve General: el código de conducta sí, vacaciones no.
- `operaciones@portal.test` puede preguntar por el plan de emergencia (Seguridad, lectura), pero
  no puede subir documentos a Seguridad y Salud.
