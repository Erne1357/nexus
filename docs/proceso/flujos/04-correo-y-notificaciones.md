# Correo y avisos: cómo le llega un aviso a una persona

> **Qué es este archivo.** Cómo funciona hoy este proceso en Nexus, reconstruido del código de `develop`
> (commit `c69e88a5`, 7 de diciembre de 2026; credenciales temporales, CF-11, el 8 de diciembre de 2026). Describe lo que el sistema hace, no lo que debería hacer. Quien cambie
> el proceso actualiza este archivo en el mismo PR. Índice y simbología: [README.md](README.md).

## Resumen

Cuando un proceso tiene algo que avisar, su módulo busca a quien ocupa el puesto que lo atiende (por permiso y
alcance) y le manda una copia del aviso a cada persona. Los avisos de los procesos siempre quedan en la campana; si la
clase del aviso lo pide, también sale un correo por la cola. La invitación de acceso, las credenciales temporales, el
aviso de cambio de correo y el enlace para restablecer la contraseña van solo por correo, sin campana. Todo correo de un aviso pasa por cuatro guardias
(su envío apagado, CE-03; carga oculta; buzón del puesto; correo solo institucional) y sale por Microsoft Graph con la cuenta de envío que conectó el admin. Lo que compete al puesto va al
buzón del puesto y, si el puesto aún no tiene buzón, espera hasta que el admin lo capture. El admin atiende todo desde
«Correos y colas» y «Buzones de puesto»; la persona abre sus avisos desde la campana.

## Actores

| Actor | Permiso o puesto en el código | Qué hace aquí |
|---|---|---|
| Administrador | `admin`; candados `core.mail.view`, `core.mail.connect`, `core.mail.view_mailboxes`, `core.mail.manage_mailboxes`, `core.queue.view`, `core.queue.manage` (CF-03: no se dan a otro puesto) | Conecta, prueba y desconecta la cuenta de envío; captura, edita y desactiva buzones de puesto; reintenta o descarta correos de puesto y trabajos fallidos; consulta el registro de correos |
| Persona que recibe | Cualquier usuario activo con sesión | Ve sus avisos en la campana, los abre y los marca leídos; recibe el correo en su institucional o en el buzón de su puesto |
| Módulo que avisa | Una Action del módulo con `RecipientsQuery::holders()` y `NotifyHolders`, o `$user->notify()` para un aviso de persona | Decide qué se avisa, a qué permiso y alcance, y si lleva correo |
| Microsoft 365 | Microsoft Graph con permisos delegados ([ADR-0032](../../decisiones/0032-correo-por-microsoft-graph.md)) | Da los tokens de la cuenta de envío y manda el correo como esa cuenta |
| Nexus (automático) | Listeners de `NotificationSending`, `MessageSent` y `JobFailed`; transporte `microsoft-graph`; jobs `ReleaseHeldPositionMailsJob` y `SendHeldPositionMail` | Aplica las guardias, manda, reintenta, anota cada correo y libera los correos en espera |

## Diagrama

### Diagrama general: de un aviso a la campana y al correo

```mermaid
flowchart TB
    subgraph SIS["Nexus (automático)"]
        G0(["Un proceso tiene algo que avisar"])
        G1{"¿El aviso es para quien ocupa un puesto?"}
        G2[["Busca a quienes tienen el permiso y el alcance"]]
        G3[["Manda una copia a cada persona, con su puesto"]]
        G4[["Manda el aviso a la persona"]]
        G9{"¿Es un aviso de la campana?"}
        G5[["Guarda el aviso en la campana"]]
        G6{"¿Esta copia también lleva correo?"}
        G7[["Manda el correo, casi siempre por la cola"]]
        G8(["Solo en la campana"])
    end
    subgraph PER["Persona que recibe"]
        P1["Ve el aviso en la campana"]
        P2["Lee el correo"]
    end
    G0 --> G1
    G1 -->|"sí"| G2
    G2 --> G3
    G3 --> G5
    G1 -->|"no"| G4
    G4 --> G9
    G9 -->|"sí"| G5
    G9 -->|"no"| G7
    G5 --> G6
    G6 -->|"no"| G8
    G6 -->|"sí"| G7
    G5 -.->|"avisa"| P1
    G7 -.->|"avisa"| P2
```

Los avisos de los procesos (los que heredan de `NexusNotification`) siempre quedan en la campana. Van solo por correo,
sin campana, la invitación de acceso, las credenciales temporales (CF-11), el aviso al correo anterior cuando cambia el
correo y el enlace para restablecer la contraseña (de [Acceso y cuenta](01-acceso-y-cuenta.md)), además del correo de prueba de la cuenta de envío. En un
aviso de puesto, solo la primera copia de cada puesto lleva el correo; las demás copias de ese puesto se quedan en la
campana. Cada correo es de un envío (la llave que da `mailDispatch()` del aviso, CE-03) y sale solo si ese envío
está encendido en «Correos y colas › Envíos»; todos nacen apagados. Apagado, el aviso se queda en la campana y su
correo no pasa de la primera guardia del camino de abajo.

### El camino de un correo

```mermaid
flowchart TB
    subgraph SIS["Nexus (automático)"]
        R0(["Va a salir el correo de un aviso"])
        R1{"¿Es de la carga y la carga está oculta?"}
        R2[["No lo manda; la campana queda igual"]]
        R3{"¿Es aviso de puesto?"}
        R3B{"¿Otra copia de ese puesto ya lleva el correo?"}
        R4{"¿El puesto tiene buzón activo?"}
        R5[["Lo guarda en espera, cifrado"]]
        R6[["Va al buzón del puesto"]]
        R7[["Va al correo de la persona; sin él, no sale"]]
        R8{"¿Todo destino es institucional o hay excepción declarada?"}
        R9[["Lo bloquea y lo anota como «Bloqueado»"]]
        R10{"¿Hay cuenta de envío conectada y vigente?"}
        R11[["Renueva el token si vence pronto"]]
        R12[["Lo manda con Microsoft Graph"]]
        R13{"¿Microsoft lo aceptó?"}
        R14[["Lo anota como «Enviado»"]]
        R18{"¿Lo mandaba un trabajo de la cola?"}
        R19[["Quien lo mandó ve el error; no se anota"]]
        R15{"¿Quedan intentos en la cola?"}
        R16[["La cola lo vuelve a intentar"]]
        R17[["Queda en trabajos fallidos; si era aviso en cola, «Fallido»"]]
    end
    subgraph ADM["Admin"]
        D1["Reintenta o descarta el trabajo fallido"]
    end
    R0 --> R1
    R1 -->|"sí"| R2
    R1 -->|"no"| R3
    R3 -->|"sí"| R3B
    R3B -->|"sí"| R2
    R3B -->|"no"| R4
    R4 -->|"no"| R5
    R4 -->|"sí"| R6
    R3 -->|"no"| R7
    R6 --> R8
    R7 --> R8
    R8 -->|"no"| R9
    R8 -->|"sí"| R10
    R10 -->|"no"| R18
    R10 -->|"sí"| R11
    R11 --> R12
    R12 --> R13
    R13 -->|"sí"| R14
    R13 -->|"no"| R18
    R18 -->|"no"| R19
    R18 -->|"sí"| R15
    R15 -->|"sí"| R16
    R16 --> R10
    R15 -->|"no"| R17
    R17 --> D1
```

### Correos de puesto en espera

```mermaid
flowchart TB
    subgraph ADM["Admin"]
        H1["Captura o reactiva el buzón del puesto"]
        H8["Reintenta un correo fallido"]
        H9["Descarta un correo en espera o fallido"]
    end
    subgraph SIS["Nexus (automático)"]
        H0(["El correo de un puesto sin buzón queda en espera"])
        H2[["Barrido de los correos en espera"]]
        H3{"¿Su puesto tiene buzón y no es de la carga oculta?"}
        H4[["Lo toma y encola su envío, un trabajo por correo"]]
        H5{"¿Salió?"}
        H6(["Enviado al buzón del puesto"])
        H7{"¿La cola ya se rindió 3 veces con él?"}
        H10[["Vuelve a la espera con un intento más"]]
        H11[["Queda fallido"]]
        H12(["Descartado: ya no se manda"])
    end
    H0 --> H2
    H1 --> H2
    H2 --> H3
    H3 -->|"no"| H0
    H3 -->|"sí"| H4
    H4 --> H5
    H5 -->|"sí"| H6
    H5 -->|"no"| H7
    H7 -->|"no"| H10
    H10 --> H2
    H7 -->|"sí"| H11
    H11 --> H8
    H8 --> H2
    H0 --> H9
    H11 --> H9
    H9 --> H12
```

El barrido corre al capturar o reactivar un buzón, al reintentar un correo fallido y cada 15 minutos.

### Cuenta de envío

```mermaid
flowchart TB
    subgraph ADM["Admin"]
        M0(["En Correos y colas, tarjeta «Cuenta de envío»"])
        M2["Pulsa «Conectar con Microsoft»"]
        M6["Pulsa «Enviar correo de prueba»"]
        M9["Pulsa «Desconectar» y confirma"]
    end
    subgraph MSF["Microsoft 365"]
        M3["Inicia sesión con la cuenta de envío y da el permiso"]
    end
    subgraph SIS["Nexus (automático)"]
        M1{"¿La app de Azure está bien configurada?"}
        M1N[["Dice qué falta en la configuración"]]
        M4{"¿El regreso es de su conexión de hace menos de 10 minutos?"}
        M4N[["Avisa que no se conectó"]]
        M5[["Cambia el código por tokens y guarda la cuenta"]]
        M7{"¿Hay un correo institucional a dónde mandarla?"}
        M7N[["No la manda y dice por qué"]]
        M8[["La manda en el acto, sin cola"]]
        M10[["Borra la cuenta y sus tokens"]]
        M11[["Microsoft ya no renueva el token: marca «Venció»"]]
    end
    M0 --> M2
    M2 --> M1
    M1 -->|"no"| M1N
    M1 -->|"sí"| M3
    M3 --> M4
    M4 -->|"no"| M4N
    M4 -->|"sí"| M5
    M5 --> M6
    M6 --> M7
    M7 -->|"no"| M7N
    M7 -->|"sí"| M8
    M0 --> M9
    M9 --> M10
    M11 --> M2
```

### Abrir un aviso de la campana

```mermaid
flowchart TB
    subgraph PER["Persona que recibe"]
        B0(["Ve el globo con los avisos sin leer"])
        B1["Abre la campana y toca un aviso"]
        B9["Pulsa «Marcar todas como leídas»"]
    end
    subgraph SIS["Nexus (automático)"]
        B2[["Lo marca leído"]]
        B3{"¿Lleva a una pantalla de la carga cerrada para su puesto?"}
        B4{"¿La pantalla y lo avisado siguen a su alcance?"}
        B5[["Avisa que no está disponible y se queda"]]
        B6{"¿El aviso es de otro puesto que tiene?"}
        B7[["Cambia su perfil a ese puesto"]]
        B12{"¿El aviso trae un periodo distinto al de su credencial?"}
        B8[["Pone la credencial en el periodo del aviso"]]
        B10(["Abre la pantalla en la modalidad y el campus del aviso"])
        B11[["Marca leídas las que la campana le muestra"]]
    end
    B0 --> B1
    B1 --> B2
    B2 --> B3
    B3 -->|"sí"| B5
    B3 -->|"no"| B4
    B4 -->|"no"| B5
    B4 -->|"sí"| B6
    B6 -->|"sí"| B7
    B6 -->|"no"| B12
    B7 --> B12
    B12 -->|"sí"| B8
    B12 -->|"no"| B10
    B8 --> B10
    B0 --> B9
    B9 --> B11
```

## Estados

### Cuenta de envío (`MailConnectionState`)

```mermaid
stateDiagram-v2
    [*] --> disconnected
    disconnected --> connected : El admin conecta la cuenta
    connected --> expired : Microsoft ya no renueva el token al mandar un correo
    expired --> connected : El admin reconecta
    connected --> disconnected : El admin desconecta
    expired --> disconnected : El admin desconecta
```

| Estado (valor en el código) | Cómo lo ve el usuario | Qué significa |
|---|---|---|
| `unconfigured` | «Sin configurar» | Faltan variables de la app de Azure o el inquilino es uno común (`common`, `organizations`, `consumers`). Sale de la configuración del servidor, no de una Action; «Conectar con Microsoft» dice qué falta |
| `disconnected` | «Sin conectar» | No hay cuenta de envío: ningún correo sale y los de la cola fallan |
| `connected` | «Conectada» | Hay una cuenta (siempre una sola); reconectar la reemplaza. El remitente es esa cuenta aunque `MAIL_FROM_ADDRESS` diga otra |
| `expired` | «Venció» | Microsoft respondió que ya no renueva el token (`invalid_grant`); los correos fallan en la cola hasta reconectar |

### Registro de correos (`MailStatus`)

Cada renglón de `mail_log` se agrega una vez y no cambia, así que no hay transiciones.

| Estado (valor en el código) | Cómo lo ve el usuario | Qué significa |
|---|---|---|
| `sent` | «Enviado» | El transporte mandó el correo (`MessageSent`) |
| `failed` | «Fallido» | El trabajo de la cola que lo mandaba agotó sus intentos (`JobFailed`), con el error sin secretos |
| `failed` con el motivo que empieza por «Bloqueado (CE-01)» | «Bloqueado» | La guardia de CE-01 no lo dejó salir: alguna dirección no es institucional y el aviso no tiene excepción declarada |

### Correo de puesto en espera (`held_position_mails`)

No es un enum: el estado sale de las columnas `released_at`, `failed_at` y `discarded_at`. Los ids del diagrama son
descriptivos.

```mermaid
stateDiagram-v2
    [*] --> en_espera : El puesto no tiene buzón al salir el correo
    en_espera --> tomado : Su puesto ya tiene buzón y el barrido lo toma
    tomado --> en_espera : La carga se ocultó, el buzón se desactivó o la cola se rindió con menos de 3 intentos
    tomado --> fallido : Tercera vez que la cola se rinde o ya no se puede volver a armar
    tomado --> [*] : Salió al buzón
    fallido --> en_espera : El admin lo reintenta
    en_espera --> descartado : El admin lo descarta
    fallido --> descartado : El admin lo descarta
```

| Estado | Cómo lo ve el usuario | Qué significa |
|---|---|---|
| En espera (`released_at`, `failed_at` y `discarded_at` vacíos) | En «Buzones de puesto», agrupado por puesto con «Sin buzón» y «Capturar buzón», o «Por salir» si su puesto ya tiene buzón | Espera a que su puesto tenga buzón; si es de la carga, también a que la carga se muestre |
| Tomado (`released_at` lleno) | Ya no sale en la pantalla | Se tomó para mandarse; el renglón queda así también después de salir. Lo enviado se ve en el registro de correos |
| Fallido (`failed_at` lleno) | «Falló», con «Reintentar» y «Descartar» | La cola se rindió 3 veces o la notificación guardada ya no se puede volver a armar |
| Descartado (`discarded_at` lleno) | Ya no sale en la pantalla | Ya no se manda; el renglón no se borra y la campana no cambia |

## Paso a paso

| # | Quién | Dónde (pantalla y ruta) | Qué hace (Action) | Condiciones | Qué cambia | A quién avisa |
|---|---|---|---|---|---|---|
| 1 | Admin | Correos y colas `/configuracion/correos-y-colas` (`core.mail-and-queues`), tarjeta «Cuenta de envío», «Conectar con Microsoft» | `MicrosoftSignIn::begin` (sin Action: solo sesión) | `core.mail.connect`. La app de Azure configurada; si no, toast «La app de Azure no está configurada» con lo que falta | Guarda en la sesión un `state` y el verificador de PKCE y lleva a la página de Microsoft | — |
| 2 | Admin (regreso de Microsoft) | `/configuracion/correo/microsoft/callback` (`core.mail-connection.callback`) | `ConnectMailAccount` | `core.mail.connect`. El `state` coincide, lo inició el mismo usuario y hace menos de 10 minutos; Microsoft dio el código. Si algo falla, vuelve a la tarjeta con «No se conectó la cuenta de envío» y el motivo | Una sola conexión en `mail_connections` con los tokens cifrados; si había otra, la reemplaza. Bitácora con la cuenta y la anterior, sin tokens | — |
| 3 | Admin | Tarjeta, «Enviar correo de prueba» | `SendTestMail` | Cuenta conectada y sin vencer. Va al correo del admin si es institucional; si no, a la cuenta de envío; si ninguno lo es, no sale y lo dice (CE-01) | Sale en el acto, sin cola, siempre por `microsoft-graph`; queda en el registro de correos. Sin bitácora. Si falla, el error sale en pantalla y no se anota | El destino elegido |
| 4 | Admin | Tarjeta, «Desconectar» (con confirmación) | `DisconnectMailAccount` | `core.mail.connect` | Borra la conexión con sus tokens; desde ese momento ningún correo sale y los de la cola fallan. No revoca nada en Microsoft. Bitácora con la cuenta | — |
| 5 | Módulo que avisa (automático) | Dentro de la Action del proceso | `RecipientsQuery::holders()` y `NotifyHolders` | Ver «La regla general» más abajo | Una notificación `database` por persona, con su puesto en `data.role`; si es aviso de puesto, el correo solo en la primera copia de cada puesto | Quien ocupa el puesto |
| 6 | Nexus (automático) | Al salir cada correo de un aviso, en la cola | Guardias `SkipDisabledMailDispatch`, `HoldAcademicLoadMail`, `HoldPositionMail` (`RecordHeldPositionMail`) y `GuardMailRecipient` | En ese orden; la primera que dice «no» cancela el correo de ese destinatario | Envío apagado o aviso sin envío (CE-03): no sale y no queda en espera. Carga oculta: no sale. Puesto sin buzón: queda en espera. Destino no institucional sin excepción: «Bloqueado» en el registro. La campana no se toca en ningún caso | — |
| 7 | Nexus (automático) | Transporte `microsoft-graph` | `MicrosoftGraphTransport`, `RefreshMailToken`, `RecordMailConnectionUse`; registro con `LogSentMail` y `LogFailedQueuedMail` (`RecordMail`) | Cuenta conectada y vigente | Manda con `POST /me/sendMail`. Anota en la cuenta la última hora de uso o el último error, y en el registro cada correo enviado o fallido, con la llave de su envío (`mail_log.dispatch`) | El destino |
| 8 | Admin | Buzones de puesto `/configuracion/buzones-de-puesto` (`core.position-mailboxes`): «Agregar buzón», «Capturar buzón» (en un grupo que espera) o «Editar» | `SavePositionMailbox` | `core.mail.manage_mailboxes`. Un puesto con alcance (no admin, docente ni alumno); solo las columnas de alcance que el rol admite, y que existan; correo institucional; un solo buzón activo por puesto y alcance exactos | Buzón activo (editar uno inactivo lo reactiva), en minúsculas; bitácora. Después del commit, `PositionMailboxSaved` encola el barrido de los correos en espera | — |
| 9 | Admin | Buzones de puesto, menú del buzón, «Desactivar» (con confirmación) | `DeactivatePositionMailbox` | `core.mail.manage_mailboxes`; buzón activo | `is_active` en falso, nunca se borra; bitácora. Los correos nuevos de ese puesto esperan, salvo que otro buzón activo lo cubra | — |
| 10 | Nexus (automático) | Cola, al guardar un buzón, al reintentar un correo y cada 15 minutos | `ReleaseHeldPositionMails` (job `ReleaseHeldPositionMailsJob`) | Correos en espera, del más viejo al más nuevo, cuyo puesto hoy resuelve a un buzón activo; con la carga oculta, no toma los de la carga | Marca `released_at` (cada uno se toma una sola vez) y encola un `SendHeldPositionMail` por correo en la cola `bulk` | — |
| 11 | Nexus (automático) | Cola `bulk` | `DeliverHeldPositionMail` | Sigue tomado, sin fallar ni descartar | Lo manda solo por correo y por las mismas guardias. Si la carga se ocultó, su envío está apagado (CE-03) o el buzón se desactivó, vuelve a la espera en el mismo renglón. Si no se puede volver a armar, queda fallido. El trabajo hace 3 intentos (espera 60 s y 300 s); si se rinde, el correo vuelve a la espera con un intento más, y al tercero queda fallido | El buzón del puesto |
| 12 | Admin | Buzones de puesto, lista de correos, «Reintentar» | `RetryHeldPositionMail` | `core.mail.manage_mailboxes`; correo fallido y no descartado | Vuelve a la espera con los intentos en cero; bitácora; después del commit encola el barrido. Toast «Sale en cuanto su puesto tenga buzón» | — |
| 13 | Admin | Buzones de puesto, lista de correos, «Descartar» | `DiscardHeldPositionMail` | `core.mail.manage_mailboxes`; en espera o fallido (no tomado) y no descartado | `discarded_at`; no se borra, la campana no cambia; bitácora | — |
| 14 | Admin | Correos y colas, pestaña «Colas», menú del trabajo, «Reintentar» | `RetryFailedJob` | `core.queue.manage`; el trabajo sigue en los fallidos (si no, «Ese trabajo ya no está en los fallidos») | Bitácora con el trabajo, la cola y el error; `queue:retry` lo saca de `failed_jobs` y lo encola con los intentos en cero | — |
| 15 | Admin | Correos y colas, pestaña «Colas», menú del trabajo, «Descartar» (con confirmación) | `ForgetFailedJob` | `core.queue.manage` | Lo borra de `failed_jobs` sin correrlo; bitácora | — |
| 16 | Admin | Correos y colas, pestaña «Correos»; «Ver error» de un trabajo en un panel | Solo lectura: `MailLogQuery`, `FailedJobsQuery`, `QueueSizesQuery` | `core.mail.view`, `core.queue.view` | Registro con búsqueda, tipo, estado y fechas (sin el cuerpo del correo); trabajos que esperan por cola y fallidos. La pestaña «Invitaciones» es de [Acceso y cuenta](01-acceso-y-cuenta.md). La pestaña «Envíos» (1.162, CE-03) lista los envíos del catálogo por área con su interruptor (`core.mail.connect`; quien solo ve el registro los ve deshabilitados), su último envío y un drawer «Información»; `?tab=dispatches` la abre directo | — |
| 17 | Persona | Campana de la banda o «Todas las notificaciones» `/notificaciones` (`core.notifications`), tocar un aviso | `OpenNotification` | Solo sus avisos y siendo el usuario de la sesión | Lo marca leído. Si se puede abrir: cambia a su puesto si es otro suyo; si el aviso trae periodo y no es el «Carga» de su credencial, lo deja ahí (si es el periodo vigente, la credencial vuelve a la omisión); y lo lleva a la pantalla con `?modalidad=` y `?campus=`. Si no, toast con el motivo | — |
| 18 | Persona | Campana o «Todas las notificaciones», «Marcar todas como leídas» | `MarkAllNotificationsRead` | Solo las suyas | Marca leídas las que la campana le muestra; en la página, solo las del tipo filtrado. Las que llevan a una pantalla de la carga cerrada para él se quedan sin leer | — |

## Reglas que aplican

- `CE-01` — correo solo institucional: un dominio de `nexus.institutional_email_domains` (por omisión
  `cdjuarez.tecnm.mx`) o el dominio con que Nexus arma los correos. El correo de una persona es el de su usuario si es
  institucional; si no, el que den Faculty (su ficha de docente) o Students (su número de control); si no, no le sale
  correo. Solo `AccessInvitation` (SEL-13) y `SelectionTeacherNotice` y sus hijas (SEL-15 y SEL-16, «Confirma tus
  horas») pueden ir a un personal, y solo si la instancia lo pide. `GuardMailRecipient` cancela el resto y lo anota como bloqueado.
  Las credenciales temporales (`TemporaryCredentials`) van solo al institucional; no son excepción.
- `CE-02` — lo que compete al puesto (hoy `CatalogReviewsPending`, `LoadRepublished`,
  `ChangeAlternativeMovesCareerGroup` y `SelectionFinishedWithPending`) va al buzón del puesto; el puesto es el
  nombramiento por el que la persona cubre lo avisado. Gana el buzón activo más específico (columnas vacías son
  comodín; a la par, el más viejo). Sin buzón, el correo espera.
- `CE-03` — «Envíos de correo»: cada correo es de un envío que declara su módulo (`mailDispatches()`) y sale solo
  con ese envío encendido en «Correos y colas › Envíos»; todos nacen apagados, también los manuales, y un aviso sin
  envío (`HasMailDispatch`) nunca sale por correo. Lo decide `SkipDisabledMailDispatch`, el primer listener de
  `NotificationSending`, al mandar: un correo en cola al apagar su envío no sale, lo apagado no queda en espera del
  buzón del puesto y nada se reenvía al encenderlo. La campana no se toca. Un correo de puesto retenido que se libera
  con su envío apagado vuelve a la espera (`DeliverHeldPositionMail`). Reemplazó a «Correos automáticos» y a SEL-24.
- `CF-S8` — cada correo que sale o falla en la cola queda en el registro, sin el cuerpo. Un correo sin cola que falla
  lanza en quien lo manda y no se anota. El registro anota las credenciales temporales como cualquier correo (destino,
  asunto, tipo «Credenciales temporales»), sin el cuerpo ni la contraseña.
- `CF-S9` — una sola cuenta de envío por Microsoft Graph con permisos delegados; a lo más 5 correos cada 15 segundos;
  conectar, desconectar y probar son solo del admin.
- `CF-03` — `core.mail.*` y `core.queue.*` son candados del admin.
- `MN-05` — con la carga oculta, sus avisos (`AcademicLoadNotice`) no salen por correo a nadie; la campana los guarda,
  no los cuenta ni los muestra a quien no la ve, y «Marcar todas» no los toca.
- `MN-06` — al jefe y al JPD la campana solo les cuenta y muestra los avisos de la carga de la etapa de su carga, con
  la etapa del periodo del aviso.
- `CV11` — ejemplo de aviso que elige su dirección (`RoutesMailAddress`): el de catálogos pendientes va al
  institucional de la ficha del jefe, o al de su usuario, nunca al personal.
- `MS14` (supuesto por confirmar) y `AZ-S8` — abrir un aviso lo lleva a la modalidad y el campus del aviso si todavía
  trabaja en ellos, y con el puesto del aviso aunque ya no lo tenga (sin él, no está disponible).

## Lo que hace solo el sistema

### La regla general: avisar a quien ocupa un puesto

Cualquier módulo avisa así, sin conocer a las personas:

1. **A quién.** `RecipientsQuery::holders($permiso, $objetivo)` da los usuarios activos que tienen un nombramiento
   vigente de un puesto al que hoy se le concede el permiso (`GrantTable`) y cuyo alcance cubre el objetivo
   (`Target::of(modality:, unit:, career:, campus:)`), con la misma regla que las policies: un nombramiento sin campus
   vale en cualquier campus activo y uno sobre una unidad cubre las de su subárbol. Cada persona va una vez, con el
   primer puesto que lo cubre y el nombramiento más específico de ese puesto. El admin no recibe por ser admin; solo si
   además tiene el nombramiento. `holdersByKey()` hace lo mismo para varios objetivos a la vez.
2. **Una copia por persona.** `NotifyHolders::handle($destinatarios, $aviso)` clona el aviso para cada persona, le pone
   el puesto (`addressedTo($rol, $nombramiento)`, guardado en `data.role`) y la notifica. Si el aviso es de puesto
   (`PositionNotice`), solo la primera copia de cada puesto (mismo rol y alcance) lleva el correo; las demás van solo a
   la campana. Dos puestos distintos que resuelven al mismo buzón le mandan un correo cada uno.
3. **Lo decide la clase del aviso** (en `<Modulo>/Notifications`, hija de `NexusNotification`): los canales (`via()`:
   siempre `database`; `mail` si tiene a dónde mandarlo o si es aviso de puesto; si el correo sale lo decide su envío,
   CE-03), la llave de su envío (`HasMailDispatch::mailDispatch()`), la dirección (`RoutesMailAddress` o
   el institucional de la persona), si sale por la cola (`ShouldQueue`; hoy todas las hijas de `NexusNotification` que
   llevan correo), si es de la carga (`AcademicLoadNotice`) o de puesto (`PositionNotice`), y cuándo deja de poder
   abrirse (`unavailableReason`).

Un aviso de persona (al docente, a quien pidió algo) no pasa por `NotifyHolders`: el módulo llama `$user->notify()`.

Ejemplo, de `app/Modules/AcademicLoad/Actions/Proposals/NotifyProposalSubmitted.php`:

```php
$heads = $this->recipients->holders(AcademicLoadPermission::ProposalReviewDecide, Target::of(modality: $proposal->modality_id, unit: $department->getKey()));
$notified += $this->notifyHolders->handle($heads, new ProposalSubmitted($proposal, $department, (int) $row->subjects, (int) $row->groups, $resubmitted))->count();
```

### El envío

- El trabajador de la cola atiende `default` y `bulk` con 3 intentos y 10 segundos entre ellos (`compose.yaml`). En
  producción `MAIL_MAILER=microsoft-graph`; en desarrollo y en la demo el correo cae en Mailpit
  ([ADR-0024](../../decisiones/0024-mailpit-para-el-correo-en-desarrollo-y-demo.md)).
- Fuera de los avisos de los procesos, dos correos no se encolan como notificación: el correo de prueba sale en la
  misma petición, y el enlace para restablecer la contraseña (`PasswordResetLink`) no viaja en la cola porque lleva el
  token: desde «¿Olvidaste tu contraseña?» lo manda un trabajo propio de la cola (`SendPasswordResetLinkJob`) y desde el
  panel del admin sale en la misma petición (`SendUserPasswordReset`); sin cuenta de envío conectada esa entrada sale
  deshabilitada (CF-08), y «Restablecer sin correo» (`ResetUserPasswordToDefault`, CF-10) no usa Notification, Mail ni cola. Uno que falla en la petición le muestra el error
  a quien lo pidió y no se anota en el registro.
- `TemporaryCredentials` (CF-11) lleva la contraseña temporal y sale de la cola cifrado (`ShouldBeEncrypted`, también en
  `failed_jobs`). A diferencia de los demás avisos, se encola antes del commit de quien lo manda: si no se puede encolar,
  la contraseña no cambia. Si se encola y el servicio de correo no lo entrega (la cola agota sus intentos), la contraseña
  nueva ya quedó: el correo queda «Fallido» y el admin lo reintenta en «Correos y colas», donde llega la misma
  contraseña, o vuelve a mandar las credenciales, que llegan con otra. En «Turnos del día» del orden de selección la
  línea de acceso del docente lo dice («El correo de credenciales no salió: vuelve a enviarlas», sin el error), leído del
  registro de correos: el último de tipo `TemporaryCredentials` de su usuario o de su correo institucional. Si la cola está detenida, el correo queda
  pendiente, no fallido, y sale cuando la cola vuelve a correr. Antes de cambiar nada, `SendTemporaryCredentials` revisa
  que el correo salga de verdad: con el transporte `log` o `array` no lo manda, porque la contraseña quedaría escrita en
  el registro (ADR-0024, la misma comprobación `MailConnectionQuery::keepsMailInClear()` con la que el enlace de
  restablecer sale sin el enlace). Tampoco lo manda sin cuenta de envío conectada (CF-08).
- `MicrosoftGraphTransport` falla en el acto si la app de Azure está mal configurada, si no hay cuenta o si venció.
  Lleva su propio ritmo (5 correos cada 15 s, contado entre todos los trabajadores); dentro de la cola espera hasta 30
  segundos por correo, en una petición web no espera. Ante un 401 renueva el token una vez; ante un 429, o un 503 con
  `Retry-After`, espera lo que pide Microsoft (30 s si no lo dice) hasta dos veces. Cualquier error sale como
  `TransportException` y la cola reintenta.
- `RefreshMailToken` renueva el token si le quedan menos de 5 minutos, con la fila bloqueada para que dos trabajadores
  no renueven a la vez. Si Microsoft responde `invalid_grant`, marca la cuenta vencida y deja bitácora; la renovación de
  rutina no deja bitácora.
- `LogSentMail` (en `MessageSent`) anota todo correo que sale, con su tipo y sus destinatarios. `LogFailedQueuedMail`
  (en `JobFailed`) anota como fallido el correo de un `SendQueuedNotifications` con canal `mail` o de un
  `SendQueuedMailable` que agotó sus intentos. Las fallas de `SendHeldPositionMail` no se anotan ahí: quedan en el
  renglón del correo de puesto y en los trabajos fallidos. Anotar nunca rompe el envío.

### Tareas programadas y eventos

- Cada 15 minutos, `ReleaseHeldPositionMailsJob` (también al guardar un buzón, por `PositionMailboxSaved`, y al
  reintentar un correo de puesto). Es único mientras espera y no se encima con otro que corre.
- Cada minuto, el latido de la salud: el scheduler encola `RecordQueueHeartbeat` para comprobar que la cola trabaja.
- `PositionMailboxDeactivated` se despacha al desactivar un buzón; hoy nadie lo escucha.

### La campana

- Está en la banda de toda pantalla con sesión y se carga en diferido. Se refresca cada minuto mientras se ve y cuando
  otra parte de la pantalla cambia los avisos. Muestra los no leídos (más de 99 dice «99+»), los 15 más recientes y
  «Ver todas (N)», que lleva a «Todas las notificaciones» (25 por página, filtro Todas o Sin leer `?filtro=`, por tipo
  `?tipo=`, agrupadas por día). Si la persona tiene más de un puesto, cada aviso dice el suyo.
- Al abrir un aviso, `OpenNotification` lo marca leído antes de revisar si se puede abrir. No está disponible si lleva
  a una pantalla de la carga cerrada para el puesto del aviso (MN-05, MN-06), si su clase dice que ya no aplica (por
  ejemplo, el departamento se borró o ya no es su jefe), si la ruta ya no existe o no acepta los parámetros, si ya no
  trabaja en la modalidad o el campus del aviso, o si el periodo del aviso ya no existe. Si se puede, cambia de perfil
  (con carga completa de la pantalla) y, solo si el aviso trae periodo y es otro que el «Carga» de la credencial, deja
  la credencial en él (si es el periodo vigente, vuelve a la omisión). Un aviso con modalidad o campus pero sin periodo
  no mueve la credencial.
- Los avisos no se borran.

### Qué ve cada actor por omisión

- **Toda persona con sesión** ve la campana en la banda. «Todas las notificaciones» no está en el menú: se llega con
  «Ver todas».
- **Admin**: «Correos y colas» y «Buzones de puesto» en Administración › Configuración. Nadie más las ve (candados de
  CF-03).
- **Quien no ve la carga académica** (con «Mostrar la carga académica» apagado, MN-05): la campana no le cuenta ni le
  muestra los avisos que llevan a una pantalla de la carga; vuelven al encenderlo.
- **Jefe de departamento y JPD** (MN-06, con «Mostrar a jefes y JPD las pantallas de su etapa» encendido, como viene de
  fábrica): la campana solo les cuenta y muestra los avisos de la carga de las pantallas de la etapa de su carga, con la
  etapa del periodo del aviso.
- El enfoque del jefe (MN-08, MN-09) solo recorta el menú, no la campana: un jefe académico enfocado recibe y abre avisos
  de pantallas que no ve en su menú.

## Dónde está en el código

- Actions: `app/Modules/Core/Actions/ConnectMailAccount.php`, `DisconnectMailAccount.php`, `RefreshMailToken.php`,
  `RecordMail.php`, `RecordMailConnectionUse.php`, `SendTestMail.php`, `SavePositionMailbox.php`,
  `DeactivatePositionMailbox.php`, `RecordHeldPositionMail.php`, `ReleaseHeldPositionMails.php`,
  `DeliverHeldPositionMail.php`, `DiscardHeldPositionMail.php`, `RetryHeldPositionMail.php`, `NotifyHolders.php`,
  `OpenNotification.php`, `MarkAllNotificationsRead.php`, `RetryFailedJob.php`, `ForgetFailedJob.php`.
- Correo: `app/Modules/Core/Mail/MicrosoftGraphTransport.php`, `MicrosoftGraph.php`, `MicrosoftSignIn.php`,
  `GraphMessage.php`; `app/Modules/Core/Http/Controllers/MicrosoftMailCallback.php`.
- Guardias y registro: `app/Modules/Core/Listeners/HoldAcademicLoadMail.php`, `HoldPositionMail.php`,
  `GuardMailRecipient.php`, `LogSentMail.php`, `LogFailedQueuedMail.php`; el orden se registra en `boot()` de
  `app/Modules/Core/CoreServiceProvider.php`.
- Avisos: `app/Modules/Core/Notifications/NexusNotification.php`, `NotificationMessage.php`, `PositionNotice.php`,
  `PositionRef.php`, `RoutesMailAddress.php`, `AcademicLoadNotice.php`, `InstitutionalMail.php`,
  `PersonMailAddresses.php`, `PersonalMailExceptions.php`, `AllowsPersonalMail.php`, `MailAccountTest.php`,
  `TemporaryCredentials.php` (CF-11);
  `User::routeNotificationForMail()` en `app/Modules/Core/Models/User.php`.
- Consultas: `app/Modules/Core/Queries/RecipientsQuery.php`, `PositionMailboxQuery.php`, `NotificationQuery.php`,
  `MailConnectionQuery.php`, `MailLogQuery.php`, `FailedJobsQuery.php`, `QueueSizesQuery.php`.
- Modelos y enums: `app/Modules/Core/Models/MailConnection.php`, `MailLog.php`, `PositionMailbox.php`,
  `HeldPositionMail.php`, `FailedJob.php`; `app/Modules/Core/Enums/MailStatus.php`, `MailConnectionState.php`;
  reglas `app/Modules/Core/Rules/PositionMailboxRules.php`.
- Jobs: `app/Modules/Core/Jobs/ReleaseHeldPositionMailsJob.php`, `SendHeldPositionMail.php`.
- Pantallas: `app/Modules/Core/Livewire/pages/mail-and-queues/`, `position-mailboxes/`, `notifications/`;
  `app/Modules/Core/Livewire/components/bell/`; `app/Modules/Core/Livewire/Concerns/OpensNotifications.php`.
- Policies: `app/Modules/Core/Policies/MailConnectionPolicy.php`, `MailLogPolicy.php`, `FailedJobPolicy.php`,
  `PositionMailboxPolicy.php`, `HeldPositionMailPolicy.php`.
- Pruebas: `tests/Feature/Core/MailConnectionTest.php`, `MicrosoftGraphTransportTest.php`, `MailRoutingTest.php`,
  `InstitutionalMailTest.php`, `MailLogListenerTest.php`, `MailAndQueuesPageTest.php`, `MailAndQueuesPolicyTest.php`,
  `FailedJobActionsTest.php`, `PositionMailboxActionsTest.php`, `PositionMailboxRoutingTest.php`,
  `PositionNoticesTest.php`, `PositionMailboxesPageTest.php`, `NotifyHoldersTest.php`, `NotificationsTest.php`,
  `NotificationsPageTest.php`, `BellTest.php`.
