-- =====================================================================
-- Sistema de Gestión de Semilleros de Investigación
-- Consultas para mostrar la base de datos semilleros_expo
--
-- Cómo usarlo en MySQL Workbench:
--   * Poner el cursor dentro de UNA consulta y pulsar Ctrl + Enter
--     (ejecuta solo esa consulta; el resultado sale abajo).
--   * Todas son SELECT o SHOW: solo leen, no cambian ningún dato.
-- =====================================================================

USE semilleros_expo;

-- 1. Todas las tablas de la base y cuántas filas tiene cada una
SELECT table_name AS tabla, table_rows AS filas_aprox
FROM information_schema.tables
WHERE table_schema = 'semilleros_expo'
ORDER BY table_name;

-- 2. Código SQL (CREATE TABLE) de las tablas principales
SHOW CREATE TABLE users;
SHOW CREATE TABLE semilleros;
SHOW CREATE TABLE proyectos;
SHOW CREATE TABLE evento_participantes;
SHOW CREATE TABLE evaluaciones;

-- 3. Relaciones (llaves foráneas): qué columna apunta a qué tabla
SELECT table_name AS tabla, column_name AS columna,
       referenced_table_name AS tabla_referenciada,
       referenced_column_name AS columna_referenciada
FROM information_schema.key_column_usage
WHERE table_schema = 'semilleros_expo'
  AND referenced_table_name IS NOT NULL
ORDER BY table_name, column_name;

-- 4. Usuarios y su rol (roles con Spatie Laravel Permission)
SELECT u.id, u.name AS nombre, u.email AS correo, r.name AS rol
FROM users u
LEFT JOIN model_has_roles mr ON mr.model_id = u.id
LEFT JOIN roles r ON r.id = mr.role_id
ORDER BY r.name, u.name;

-- 5. Semilleros con su tutor y número de integrantes
SELECT s.id, s.nombre AS semillero, s.estado, t.name AS tutor,
       COUNT(su.id) AS integrantes
FROM semilleros s
LEFT JOIN users t ON t.id = s.tutor_id
LEFT JOIN semillero_user su ON su.semillero_id = s.id
GROUP BY s.id, s.nombre, s.estado, t.name
ORDER BY s.nombre;

-- 6. Proyectos con su semillero y autor
SELECT p.codigo, p.titulo, p.estado, s.nombre AS semillero, u.name AS autor
FROM proyectos p
JOIN semilleros s ON s.id = p.semillero_id
JOIN users u ON u.id = p.autor_id
ORDER BY p.created_at DESC;

-- 7. Eventos y cuántas propuestas tiene cada uno
SELECT e.titulo AS evento, e.estado, e.fecha_inicio,
       COUNT(ep.id) AS propuestas
FROM eventos e
LEFT JOIN evento_participantes ep ON ep.evento_id = e.id
GROUP BY e.id, e.titulo, e.estado, e.fecha_inicio
ORDER BY e.fecha_inicio;

-- 8. Propuestas enviadas a eventos: estado, jurado asignado y nota
SELECT ep.id, u.name AS estudiante, e.titulo AS evento,
       ep.titulo_proyecto, ep.estado, ep.intentos_envio,
       j.name AS jurado, ep.nota_final, ep.motivo_rechazo
FROM evento_participantes ep
JOIN users u ON u.id = ep.user_id
JOIN eventos e ON e.id = ep.evento_id
LEFT JOIN users j ON j.id = ep.evaluador_id
ORDER BY ep.updated_at DESC;

-- 9. Rúbricas y sus criterios con el peso de cada uno
SELECT r.nombre AS rubrica, c.criterio, c.peso, c.puntaje_maximo
FROM rubricas r
JOIN criterio_rubricas c ON c.rubrica_id = r.id
ORDER BY r.nombre, c.id;

-- 10. Evaluaciones: nota final y puntaje de cada criterio
SELECT ev.id AS evaluacion, j.name AS jurado, r.nombre AS rubrica,
       c.criterio, d.puntaje, c.puntaje_maximo, ev.nota_final
FROM evaluaciones ev
JOIN users j ON j.id = ev.jurado_id
JOIN rubricas r ON r.id = ev.rubrica_id
JOIN detalle_evaluaciones d ON d.evaluacion_id = ev.id
JOIN criterio_rubricas c ON c.id = d.criterio_id
ORDER BY ev.id, c.id;

-- 11. Certificados emitidos
SELECT ce.codigo, ce.titulo, ce.tipo, ce.estado, ce.fecha_emision,
       u.name AS estudiante
FROM certificates ce
JOIN users u ON u.id = ce.user_id
ORDER BY ce.fecha_emision DESC;

-- 12. Auditoría: últimas 30 acciones registradas
SELECT a.created_at AS fecha, u.email AS usuario, a.accion,
       a.entidad_afectada, a.entidad_id, a.detalle
FROM auditorias a
LEFT JOIN users u ON u.id = a.usuario_id
ORDER BY a.created_at DESC
LIMIT 30;
