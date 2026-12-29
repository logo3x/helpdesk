# Actualizaciones del Helpdesk — 7 de noviembre al 29 de diciembre de 2026

**Para:** equipo de TI, coordinadores y administradores del Helpdesk.
**Versión desplegada:** `29c7ac1` (29 de diciembre de 2026).
**En una línea:** los tickets llegan solos al agente del contrato o de la zona del solicitante, los coordinadores aprueban lo que entregan sus agentes, cada uno ve sus pendientes en un solo lugar y el SLA cuenta de lunes a viernes de 7:00 a 17:00.

Cada punto trae un **Cómo comprobarlo**: son pruebas cortas para hacer en producción.

---

## 1. Asignación automática de tickets

### 1.1 Por contrato y por zona
Al crear un ticket sin asignar, el sistema busca al agente que lo debe atender:

1. **Contrato:** agentes que atienden el contrato del solicitante.
2. **Zona:** si el contrato no tiene agentes, los de la zona del solicitante.

En los dos casos solo se tienen en cuenta agentes activos del departamento del ticket (el de la categoría elegida). Si hay varios, se escoge al que tiene menos tickets abiertos. Si no hay nadie, el ticket queda sin asignar como antes.

El contrato del solicitante sale de su perfil. Si no lo tiene, sale del campo donde trabaja o de los equipos que tiene asignados en el inventario.

**Cómo comprobarlo:** asigna a un agente un contrato en *Contratos que atiende*. Luego, con un usuario de ese contrato, crea un ticket de una categoría del departamento del agente. El ticket debe quedar asignado a ese agente.

### 1.2 Zona y contrato obligatorios en el portal
Si al perfil del usuario le falta la zona o el contrato, el formulario *Crear ticket* muestra **¿Dónde trabajas?** y no deja enviar el ticket hasta que los llene. El campo es opcional. Lo que elija se guarda en su perfil y no se le vuelve a pedir.

Si el perfil ya tiene esos datos, el usuario solo ve *Tu ubicación* con un enlace a su perfil por si cambió.

**Cómo comprobarlo:** con un usuario final sin contrato, entra a *Crear ticket*. Intenta enviarlo sin zona ni contrato: debe mostrar el error. Llénalos y envíalo. Después revisa su perfil: deben aparecer la zona y el contrato.

### 1.3 Zona, campo y contrato visibles para el agente
- **Vista del ticket:** nuevo dato *Zona y campo*, con el contrato debajo.
- **Lista de tickets:** columna *Zona / campo* y filtros por *Zona*, *Campo*, *Contrato* y *De mi zona*.
- **Correo y campanita de asignación:** incluyen zona, campo y contrato.

**Cómo comprobarlo:** en la lista de tickets, usa el filtro *De mi zona*. Solo deben quedar los tickets de solicitantes de tu zona.

### 1.4 Dónde se configura
- **Configuración → Campos** (panel admin): lista de campos con su zona y su contrato. Arrancó con los campos que ya estaban escritos en usuarios e inventario.
- **Usuarios → Datos laborales:**
  - *Gerencia / Zona*, *Contrato* y *Campo* de cada persona.
  - *Contratos que atiende*, solo para agentes.
- **Proyectos / Contratos:** nueva columna con los agentes que atienden cada contrato.

---

## 2. Avisos y notificaciones

### 2.1 El aviso de asignación llega siempre
Antes, si el coordinador cambiaba *Asignado a* desde el formulario de edición del ticket, el agente no recibía aviso: solo avisaban los botones *Asignar* y *Tomar*. Ahora el correo y la campanita llegan en cualquier cambio de responsable: formulario, botones, creación del ticket o asignación automática. No se avisa a quien se asigna a sí mismo.

**Cómo comprobarlo:** como coordinador, edita un ticket y cambia *Asignado a* por otro agente. A ese agente debe llegarle el correo *Ticket asignado a ti* y la notificación en la campanita.

### 2.2 La campanita se actualiza sola
La campanita se revisa cada 30 segundos, pero el navegador casi detenía esa revisión cuando la pestaña no estaba a la vista, y había que recargar la página. Ahora se actualiza al volver a la pestaña o a la ventana, y una vez por minuto aunque esté en segundo plano.

**Cómo comprobarlo:** deja el panel abierto en una pestaña y cámbiate a otra. Asígnale un ticket a ese usuario desde otro navegador. Al volver a la pestaña, la campanita debe mostrar el aviso sin recargar.

---

## 3. SLA

### 3.1 Horario de atención: lunes a viernes, 7:00 a 17:00
El reloj del SLA solo corre en ese horario, hora de Bogotá. Las noches y los fines de semana no cuentan. Un ticket creado el domingo empieza a contar el lunes a las 7:00. La jornada sigue siendo de 10 horas, así que los tiempos configurados en *Configuración del SLA* no cambian.

Para tener en cuenta: en prioridad **Media**, la *primera respuesta* es de 2 horas hábiles. Un ticket del fin de semana vence el lunes a las 9:00 si nadie le responde antes. El correo de alerta indica en la línea *Métrica* si el aviso es de primera respuesta o de resolución.

Los tickets creados antes del cambio conservan las fechas de vencimiento calculadas con el horario anterior (8:00 a 18:00).

**Cómo comprobarlo:** crea un ticket de prioridad Media un sábado o domingo. Su vencimiento de primera respuesta debe ser el lunes a las 9:00.

### 3.2 La espera de aprobación no consume plazo
Mientras un ticket espera el visto bueno del coordinador (ver 4.1), el SLA queda medido hasta el momento en que el agente lo entregó. Si el coordinador lo devuelve, el reloj sigue desde donde iba, sin sumar los días de espera.

---

## 4. Coordinadores y agentes

### 4.1 Aprobación del coordinador
Las entregas de agentes y técnicos pasan por el visto bueno de su coordinador:

| Qué | Al entregar | Si el coordinador aprueba | Si devuelve |
|---|---|---|---|
| Ticket | Queda *Por aprobar*; el solicitante lo ve *En revisión* | Queda resuelto con la fecha de entrega del agente | Vuelve a *En progreso* con el motivo |
| Mantenimiento | Queda *Por aprobar* | Queda cumplido y se programa el siguiente ciclo | Vuelve a *Pendiente* con el motivo |
| Tarea | Queda *Por aprobar* | Queda completada | Vuelve al agente con el motivo |

- Aprueba el coordinador del mismo departamento o un administrador. Nadie aprueba su propio trabajo.
- Al devolver hay que escribir un motivo de al menos 5 caracteres.

**Cómo comprobarlo:** con un agente, resuelve un ticket asignado. Debe quedar *Por aprobar*. Con su coordinador, apruébalo desde *Pendientes del equipo*.

### 4.2 Tareas libres
El coordinador puede asignar tareas que no son tickets ni mantenimientos, con fecha límite, prioridad y evidencia opcional. Llegan avisos de asignación, entrega, revisión y vencimiento (este último a las 7:20 de la mañana).

**Cómo comprobarlo:** en `/soporte` → *Tareas*, crea una tarea para un agente. Le debe llegar el aviso en la campanita.

### 4.3 Mis pendientes y Pendientes del equipo
- **Mis pendientes (agente):** en un solo lugar, sus tickets asignados, mantenimientos, tareas y artículos de la base de conocimiento en revisión. Van ordenados del más urgente al menos urgente, con fecha límite, condiciones y lo que le devolvieron.
- **Pendientes del equipo (coordinador):**
  - Bandeja *Por aprobar* para aprobar o devolver sin salir de la página.
  - Tabla por agente con abiertos, vencidos, por vencer, devueltos, completados en 30 días y % a tiempo.
  - Detalle de cada agente.
- El saludo del escritorio muestra tarjetas iguales con los pendientes de cada uno.
- Se corrigió un error 404 al pulsar *Abrir* en un pendiente cuyo equipo o ticket era de otro departamento.

**Cómo comprobarlo:** como coordinador, entra a *Pendientes del equipo*, haz clic en un agente y pulsa *Abrir* en cualquiera de sus pendientes: debe abrir el registro.

---

## 5. Mantenimientos e inventario

- **Programar mantenimiento desde el inventario:** el botón solo aparece a quien puede crear mantenimientos. Antes llevaba a una página de error.
- **Lista de mantenimientos:** primero salen los pendientes y por aprobar, por fecha más cercana, y luego los cerrados, del más reciente al más antiguo. Hay un nuevo filtro *Fecha programada* para un día o un rango.
- **Informe de mantenimientos:** el coordinador ve lo asignado a su equipo aunque el equipo sea de otro departamento.
- **Carga masiva de inventario:** la plantilla oficial no cargaba nada porque se leía la hoja *Instrucciones*. Ahora se lee la hoja *Inventario*, y las celdas con "N/A" o "-" se toman como vacías.

**Cómo comprobarlo:** en *Mantenimientos*, usa el filtro *Fecha programada* con un solo día: deben salir solo los de ese día.

---

## 6. Otras correcciones

- **Categorías:** se corrigió el error 500 en `/admin/categories` causado por íconos que no existían. Ahora las categorías se agrupan por *Departamento*.
- **Portal:**
  - El menú en el celular ya no tapa la campana.
  - Los avisos de encuestas y *Mis activos* se muestran correctamente.
  - Los textos están en "tú".
- **Bitácora:** *Ver cambios* muestra campos y valores legibles e incluye el módulo *Tareas*. La IP queda oculta por defecto.
- **Encuestas (todas):** incluyen las de mantenimiento del equipo responsable.
- **Escritorio:** el % de cumplimiento del SLA es el mismo en todos los widgets.
- **Métricas del asistente:** se corrigió el conteo de votos útiles.
- **Respuestas predefinidas:** se respeta si son compartidas o personales.

---

## 7. Pendiente de configurar

Para que la asignación automática funcione, hay que completar estos datos en **Usuarios → Datos laborales**:

1. **A cada agente:** su *Gerencia / Zona* y sus *Contratos que atiende*.
2. **A los usuarios finales:** su *Contrato* y su *Gerencia / Zona*. Si faltan, el portal se los pedirá la próxima vez que creen un ticket.
3. **En Configuración → Campos:** la zona y el contrato de los campos que aparecen *Sin zona*.

Mientras un agente no tenga contrato ni zona, no recibirá tickets automáticamente. Los tickets de su contrato quedarán sin asignar y el coordinador tendrá que asignarlos a mano.
