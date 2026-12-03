-- =====================================================================
-- Sistema de Gestión de Semilleros de Investigación
-- SEGURIDAD: consultas para mostrar a los jurados
--
-- Poner el cursor dentro de UNA consulta y pulsar Ctrl + Enter.
-- Todas solo leen datos.
-- =====================================================================

USE semilleros_expo;

-- 1. LAS CONTRASEÑAS ESTÁN CIFRADAS (bcrypt)
--    Las 5 cuentas de prueba tienen la MISMA contraseña ("password"),
--    pero cada hash es DISTINTO: bcrypt le agrega una "sal" aleatoria.
--    $2y$ = algoritmo bcrypt · 12 = costo (2^12 = 4096 rondas).
--    Siempre miden 60 caracteres y no se pueden revertir al texto original.
SELECT email AS correo,
       password AS contrasena_guardada,
       LEFT(password, 4) AS algoritmo,
       SUBSTRING(password, 5, 2) AS costo,
       LENGTH(password) AS largo
FROM users
WHERE email LIKE '%.rol@umariana.edu.co'
ORDER BY email;

-- 2. Ninguna contraseña está guardada en texto plano
--    (todas empiezan por $2y$ y miden 60). Debe dar 0.
SELECT COUNT(*) AS contrasenas_sin_cifrar
FROM users
WHERE password NOT LIKE '$2y$%' OR LENGTH(password) <> 60;

-- 3. Roles y permisos (control de acceso con Spatie Laravel Permission)
SELECT r.name AS rol, COUNT(rp.permission_id) AS permisos
FROM roles r
LEFT JOIN role_has_permissions rp ON rp.role_id = r.id
GROUP BY r.id, r.name
ORDER BY r.name;

-- 4. Qué permisos tiene cada rol
SELECT r.name AS rol, p.name AS permiso
FROM roles r
JOIN role_has_permissions rp ON rp.role_id = r.id
JOIN permissions p ON p.id = rp.permission_id
ORDER BY r.name, p.name;

-- 5. Auditoría de seguridad: intentos fallidos y bloqueos
--    (después de 5 intentos fallidos el sistema bloquea 60 segundos)
SELECT a.created_at AS fecha, a.accion, a.detalle, a.ip_address AS ip
FROM auditorias a
WHERE a.accion IN ('login_fallido', 'bloqueo')
ORDER BY a.created_at DESC
LIMIT 20;

-- 6. Auditoría: quién inició y cerró sesión
SELECT a.created_at AS fecha, u.email AS usuario, a.accion, a.ip_address AS ip
FROM auditorias a
LEFT JOIN users u ON u.id = a.usuario_id
WHERE a.accion IN ('login', 'logout')
ORDER BY a.created_at DESC
LIMIT 20;

-- 7. Auditoría: cambios en los datos, con el valor ANTES y DESPUÉS
SELECT a.created_at AS fecha, u.email AS usuario, a.accion,
       a.entidad_afectada, a.entidad_id, a.datos_antes, a.datos_despues
FROM auditorias a
LEFT JOIN users u ON u.id = a.usuario_id
WHERE a.accion IN ('create', 'update', 'delete')
ORDER BY a.created_at DESC
LIMIT 20;

-- 8. Las sesiones se guardan en la base con un identificador aleatorio
--    (no en el navegador), junto con la IP y el navegador de cada una.
SELECT id AS id_sesion, user_id, ip_address, LEFT(user_agent, 40) AS navegador,
       FROM_UNIXTIME(last_activity) AS ultima_actividad
FROM sessions
ORDER BY last_activity DESC
LIMIT 10;
