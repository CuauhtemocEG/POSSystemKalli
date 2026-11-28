# Auditoría runtime de controllers

## Objetivo

Esta auditoría determina qué archivos bajo `controllers/` reciben tráfico real antes de
deshabilitarlos o eliminarlos por etapas.

No elimina ni modifica ningún controller.

## Preparación

Apache registra ahora las solicitudes en:

```text
/Applications/MAMP/logs/apache_access.log
```

Es necesario reiniciar MAMP/Apache para que la configuración tome efecto.

## Ejecutar la auditoría

```bash
cd /Applications/MAMP/htdocs/POSSystemKalli
python3 scripts/audit_controller_usage.py
```

Salida resumida como JSON:

```bash
python3 scripts/audit_controller_usage.py --json
```

Para utilizar otro log:

```bash
python3 scripts/audit_controller_usage.py --access-log /ruta/al/access.log
```

## Clasificación

- `RUNTIME-CONFIRMADO`: Apache recibió al menos una solicitud al archivo.
- `REFERENCIA-ESTATICA`: No hay tráfico observado, pero el archivo aparece referenciado en
  vistas, JavaScript o PHP externo.
- `SIN-REFERENCIA-Y-SIN-TRAFICO`: Sin referencia estática ni solicitud observada.

## Periodo recomendado

Mantener el acceso registrado durante al menos **30 días** y después revisar el reporte.
Para sistemas con tráfico estacional, aumentar el periodo según el ciclo operativo real.

Los primeros resultados representan solamente el periodo observado desde que Apache inició
el logging. No deben usarse como prueba de desuso sin una ventana representativa.

## Eliminación por etapas

Para un archivo clasificado como sin referencia y sin tráfico:

1. Confirmar que no se ejecuta mediante cron, tareas externas, clientes móviles o enlaces
   dinámicos.
2. Moverlo a `deprecated/controllers/` durante 30 días.
3. Revisar el log de acceso; si no aparece tráfico nuevo, retirarlo del repositorio.
4. Repetir el proceso con lotes pequeños.

No mover automáticamente archivos que sean utilidades heredadas, fpdf, scripts de
mantenimiento o impresión, porque podrían invocarse fuera de las vistas principales.
