-- =====================================================================
-- Sistema de Gestion de Semilleros de Investigacion
-- CODIGO SQL DE LA BASE DE DATOS semilleros_expo (solo estructura)
-- 29 tablas y 36 llaves foraneas. Generado a partir de las migraciones
-- de Laravel (carpeta database/migrations del proyecto).
--
-- Este archivo es para LEER y mostrar. No hace falta ejecutarlo:
-- la base ya existe y las tablas ya estan creadas.
-- =====================================================================

CREATE DATABASE IF NOT EXISTS semilleros_expo;
USE semilleros_expo;

CREATE TABLE `auditorias` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `usuario_id` bigint(20) unsigned DEFAULT NULL,
  `accion` varchar(255) NOT NULL,
  `entidad_afectada` varchar(255) NOT NULL,
  `entidad_id` varchar(255) DEFAULT NULL,
  `detalle` text DEFAULT NULL,
  `ip_address` varchar(255) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `datos_antes` json DEFAULT NULL,
  `datos_despues` json DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `auditorias_usuario_id_created_at_index` (`usuario_id`,`created_at`),
  KEY `auditorias_entidad_afectada_created_at_index` (`entidad_afectada`,`created_at`),
  KEY `auditorias_accion_created_at_index` (`accion`,`created_at`),
  KEY `auditorias_created_at_index` (`created_at`),
  CONSTRAINT `auditorias_usuario_id_foreign` FOREIGN KEY (`usuario_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=39 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `cache` (
  `key` varchar(255) NOT NULL,
  `value` mediumtext NOT NULL,
  `expiration` int(11) NOT NULL,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `cache_locks` (
  `key` varchar(255) NOT NULL,
  `owner` varchar(255) NOT NULL,
  `expiration` int(11) NOT NULL,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `certificados` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `usuario_id` bigint(20) unsigned NOT NULL,
  `proyecto_id` bigint(20) unsigned DEFAULT NULL,
  `tipo` enum('Participante','Ponente','Jurado','Coordinador') NOT NULL,
  `url_pdf` varchar(255) NOT NULL,
  `codigo_qr` varchar(255) NOT NULL,
  `fecha_emision` datetime NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `certificados_codigo_qr_unique` (`codigo_qr`),
  KEY `certificados_proyecto_id_foreign` (`proyecto_id`),
  KEY `certificados_usuario_id_tipo_index` (`usuario_id`,`tipo`),
  KEY `certificados_codigo_qr_index` (`codigo_qr`),
  CONSTRAINT `certificados_proyecto_id_foreign` FOREIGN KEY (`proyecto_id`) REFERENCES `proyectos` (`id`) ON DELETE SET NULL,
  CONSTRAINT `certificados_usuario_id_foreign` FOREIGN KEY (`usuario_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=17 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `certificates` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `codigo` varchar(255) NOT NULL,
  `titulo` varchar(255) NOT NULL,
  `descripcion` text DEFAULT NULL,
  `tipo` varchar(255) NOT NULL DEFAULT 'participacion',
  `fecha_emision` date NOT NULL,
  `estado` varchar(255) NOT NULL DEFAULT 'activo',
  `user_id` bigint(20) unsigned NOT NULL,
  `evento_id` bigint(20) unsigned DEFAULT NULL,
  `emitido_por` bigint(20) unsigned NOT NULL,
  `archivo_certificado` varchar(255) DEFAULT NULL,
  `metadata` json DEFAULT NULL,
  `observaciones` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `certificates_codigo_unique` (`codigo`),
  KEY `certificates_emitido_por_foreign` (`emitido_por`),
  KEY `certificates_user_id_estado_index` (`user_id`,`estado`),
  KEY `certificates_evento_id_estado_index` (`evento_id`,`estado`),
  KEY `certificates_codigo_index` (`codigo`),
  CONSTRAINT `certificates_emitido_por_foreign` FOREIGN KEY (`emitido_por`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `certificates_evento_id_foreign` FOREIGN KEY (`evento_id`) REFERENCES `eventos` (`id`) ON DELETE CASCADE,
  CONSTRAINT `certificates_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `criterio_rubricas` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `rubrica_id` bigint(20) unsigned NOT NULL,
  `criterio` varchar(255) NOT NULL,
  `peso` decimal(5,2) NOT NULL,
  `puntaje_maximo` int(11) NOT NULL DEFAULT 5,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `criterio_rubricas_rubrica_id_index` (`rubrica_id`),
  CONSTRAINT `criterio_rubricas_rubrica_id_foreign` FOREIGN KEY (`rubrica_id`) REFERENCES `rubricas` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=21 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `detalle_evaluaciones` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `evaluacion_id` bigint(20) unsigned NOT NULL,
  `criterio_id` bigint(20) unsigned NOT NULL,
  `puntaje` int(11) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `detalle_evaluaciones_evaluacion_id_criterio_id_unique` (`evaluacion_id`,`criterio_id`),
  KEY `detalle_evaluaciones_evaluacion_id_index` (`evaluacion_id`),
  KEY `detalle_evaluaciones_criterio_id_index` (`criterio_id`),
  CONSTRAINT `detalle_evaluaciones_criterio_id_foreign` FOREIGN KEY (`criterio_id`) REFERENCES `criterio_rubricas` (`id`) ON DELETE CASCADE,
  CONSTRAINT `detalle_evaluaciones_evaluacion_id_foreign` FOREIGN KEY (`evaluacion_id`) REFERENCES `evaluaciones` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `evaluaciones` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `proyecto_id` bigint(20) unsigned DEFAULT NULL,
  `evento_participante_id` bigint(20) unsigned DEFAULT NULL,
  `jurado_id` bigint(20) unsigned NOT NULL,
  `rubrica_id` bigint(20) unsigned NOT NULL,
  `observaciones` text DEFAULT NULL,
  `nota_final` decimal(5,2) DEFAULT NULL,
  `estado` enum('Pendiente','Evaluado') NOT NULL DEFAULT 'Pendiente',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `evaluaciones_proyecto_id_jurado_id_unique` (`proyecto_id`,`jurado_id`),
  UNIQUE KEY `evaluaciones_evento_participante_id_jurado_id_unique` (`evento_participante_id`,`jurado_id`),
  KEY `evaluaciones_jurado_id_foreign` (`jurado_id`),
  KEY `evaluaciones_proyecto_id_jurado_id_index` (`proyecto_id`,`jurado_id`),
  KEY `evaluaciones_rubrica_id_index` (`rubrica_id`),
  CONSTRAINT `evaluaciones_evento_participante_id_foreign` FOREIGN KEY (`evento_participante_id`) REFERENCES `evento_participantes` (`id`) ON DELETE CASCADE,
  CONSTRAINT `evaluaciones_jurado_id_foreign` FOREIGN KEY (`jurado_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `evaluaciones_proyecto_id_foreign` FOREIGN KEY (`proyecto_id`) REFERENCES `proyectos` (`id`) ON DELETE CASCADE,
  CONSTRAINT `evaluaciones_rubrica_id_foreign` FOREIGN KEY (`rubrica_id`) REFERENCES `rubricas` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `evento_participantes` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `evento_id` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `carrera` enum('Nutricion','Enfermeria','Ingenieria de Sistemas','Radiologia','Ingenieria Ambiental','Mecatronica','Derecho','Terapia Ocupacional') DEFAULT NULL,
  `modalidad` enum('Propuesta o idea de investigación','Investigación en curso','Investigación terminada','Ideas de negocio','Plan de negocio','Empresa puesta en marcha','Proyecto de desarrollo tecnológico e innovación') DEFAULT NULL,
  `area_participacion` enum('Ciencias Agrarias','Biológicas y del Mar','Ciencias de la Salud','Ciencias Exactas y de la Tierra','Ciencias Humanas','Ciencias Sociales','Navales y de Seguridad','Ingeniería','Lingüística, Artes y Letras') DEFAULT NULL,
  `estado` enum('pendiente','aprobado','rechazado','inscrito','asistio','no_asistio','cancelado') NOT NULL DEFAULT 'pendiente',
  `titulo_proyecto` varchar(255) DEFAULT NULL,
  `descripcion_proyecto` text DEFAULT NULL,
  `archivo_proyecto` varchar(255) DEFAULT NULL,
  `participantes` json DEFAULT NULL,
  `intentos_envio` tinyint(3) unsigned NOT NULL DEFAULT 1,
  `programacion` text DEFAULT NULL,
  `aula` varchar(255) DEFAULT NULL,
  `horario` varchar(255) DEFAULT NULL,
  `fecha_revision` timestamp NULL DEFAULT NULL,
  `revisado_por` bigint(20) unsigned DEFAULT NULL,
  `evaluador_id` bigint(20) unsigned DEFAULT NULL,
  `nota_final` decimal(5,2) DEFAULT NULL,
  `analisis_proyecto` text DEFAULT NULL,
  `fortalezas` text DEFAULT NULL,
  `debilidades` text DEFAULT NULL,
  `recomendaciones` text DEFAULT NULL,
  `estado_evaluacion` enum('sin_evaluar','en_revision','evaluado') NOT NULL DEFAULT 'sin_evaluar',
  `fecha_evaluacion` timestamp NULL DEFAULT NULL,
  `motivo_rechazo` text DEFAULT NULL,
  `observaciones` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `evento_participantes_evento_id_user_id_unique` (`evento_id`,`user_id`),
  KEY `evento_participantes_user_id_foreign` (`user_id`),
  KEY `evento_participantes_revisado_por_foreign` (`revisado_por`),
  KEY `evento_participantes_evaluador_id_foreign` (`evaluador_id`),
  CONSTRAINT `evento_participantes_evaluador_id_foreign` FOREIGN KEY (`evaluador_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `evento_participantes_evento_id_foreign` FOREIGN KEY (`evento_id`) REFERENCES `eventos` (`id`) ON DELETE CASCADE,
  CONSTRAINT `evento_participantes_revisado_por_foreign` FOREIGN KEY (`revisado_por`) REFERENCES `users` (`id`),
  CONSTRAINT `evento_participantes_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `eventos` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `titulo` varchar(255) NOT NULL,
  `descripcion` text NOT NULL,
  `imagen` varchar(255) DEFAULT NULL,
  `precio` decimal(10,2) NOT NULL DEFAULT 0.00,
  `fecha_inicio` datetime NOT NULL,
  `fecha_fin` datetime DEFAULT NULL,
  `ubicacion` varchar(255) DEFAULT NULL,
  `cupo_maximo` int(11) DEFAULT NULL,
  `estado` enum('activo','inactivo','finalizado') NOT NULL DEFAULT 'activo',
  `creado_por` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `eventos_creado_por_foreign` (`creado_por`),
  CONSTRAINT `eventos_creado_por_foreign` FOREIGN KEY (`creado_por`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `failed_jobs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `uuid` varchar(255) NOT NULL,
  `connection` text NOT NULL,
  `queue` text NOT NULL,
  `payload` longtext NOT NULL,
  `exception` longtext NOT NULL,
  `failed_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `failed_jobs_uuid_unique` (`uuid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `inscripciones_evento` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `proyecto_id` bigint(20) unsigned NOT NULL,
  `evento_id` bigint(20) unsigned DEFAULT NULL,
  `tipo` enum('ponencia','poster') NOT NULL,
  `estado` enum('Inscrito','En revisión','Aceptado','Rechazado') NOT NULL DEFAULT 'Inscrito',
  `observaciones` text DEFAULT NULL,
  `codigo_inscripcion` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `inscripciones_evento_codigo_inscripcion_unique` (`codigo_inscripcion`),
  KEY `inscripciones_evento_proyecto_id_estado_index` (`proyecto_id`,`estado`),
  KEY `inscripciones_evento_tipo_estado_index` (`tipo`,`estado`),
  KEY `inscripciones_evento_codigo_inscripcion_index` (`codigo_inscripcion`),
  KEY `inscripciones_evento_evento_id_index` (`evento_id`),
  CONSTRAINT `inscripciones_evento_evento_id_foreign` FOREIGN KEY (`evento_id`) REFERENCES `eventos` (`id`) ON DELETE CASCADE,
  CONSTRAINT `inscripciones_evento_proyecto_id_foreign` FOREIGN KEY (`proyecto_id`) REFERENCES `proyectos` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `job_batches` (
  `id` varchar(255) NOT NULL,
  `name` varchar(255) NOT NULL,
  `total_jobs` int(11) NOT NULL,
  `pending_jobs` int(11) NOT NULL,
  `failed_jobs` int(11) NOT NULL,
  `failed_job_ids` longtext NOT NULL,
  `options` mediumtext DEFAULT NULL,
  `cancelled_at` int(11) DEFAULT NULL,
  `created_at` int(11) NOT NULL,
  `finished_at` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `jobs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `queue` varchar(255) NOT NULL,
  `payload` longtext NOT NULL,
  `attempts` tinyint(3) unsigned NOT NULL,
  `reserved_at` int(10) unsigned DEFAULT NULL,
  `available_at` int(10) unsigned NOT NULL,
  `created_at` int(10) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `jobs_queue_index` (`queue`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `migrations` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) NOT NULL,
  `batch` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=40 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `model_has_permissions` (
  `permission_id` bigint(20) unsigned NOT NULL,
  `model_type` varchar(255) NOT NULL,
  `model_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`permission_id`,`model_id`,`model_type`),
  KEY `model_has_permissions_model_id_model_type_index` (`model_id`,`model_type`),
  CONSTRAINT `model_has_permissions_permission_id_foreign` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `model_has_roles` (
  `role_id` bigint(20) unsigned NOT NULL,
  `model_type` varchar(255) NOT NULL,
  `model_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`role_id`,`model_id`,`model_type`),
  KEY `model_has_roles_model_id_model_type_index` (`model_id`,`model_type`),
  CONSTRAINT `model_has_roles_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `notificaciones` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `usuario_id` bigint(20) unsigned NOT NULL,
  `remitente_id` bigint(20) unsigned DEFAULT NULL,
  `titulo` varchar(255) NOT NULL,
  `mensaje` text NOT NULL,
  `tipo` enum('info','alerta','exito','error') NOT NULL DEFAULT 'info',
  `leida` tinyint(1) NOT NULL DEFAULT 0,
  `leida_en` timestamp NULL DEFAULT NULL,
  `datos_adicionales` json DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `notificaciones_usuario_id_leida_index` (`usuario_id`,`leida`),
  KEY `notificaciones_usuario_id_created_at_index` (`usuario_id`,`created_at`),
  KEY `notificaciones_tipo_index` (`tipo`),
  KEY `notificaciones_remitente_id_foreign` (`remitente_id`),
  CONSTRAINT `notificaciones_remitente_id_foreign` FOREIGN KEY (`remitente_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `notificaciones_usuario_id_foreign` FOREIGN KEY (`usuario_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=88 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `password_reset_tokens` (
  `email` varchar(255) NOT NULL,
  `token` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `permissions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `guard_name` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `permissions_name_guard_name_unique` (`name`,`guard_name`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `proyectos` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `titulo` varchar(255) NOT NULL,
  `resumen` text NOT NULL,
  `codigo` varchar(255) NOT NULL,
  `estado` enum('Inscrito','En revisión','Aprobado','Rechazado') NOT NULL DEFAULT 'Inscrito',
  `semillero_id` bigint(20) unsigned NOT NULL,
  `autor_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `proyectos_codigo_unique` (`codigo`),
  KEY `proyectos_semillero_id_estado_index` (`semillero_id`,`estado`),
  KEY `proyectos_autor_id_estado_index` (`autor_id`,`estado`),
  CONSTRAINT `proyectos_autor_id_foreign` FOREIGN KEY (`autor_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `proyectos_semillero_id_foreign` FOREIGN KEY (`semillero_id`) REFERENCES `semilleros` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `role_has_permissions` (
  `permission_id` bigint(20) unsigned NOT NULL,
  `role_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`permission_id`,`role_id`),
  KEY `role_has_permissions_role_id_foreign` (`role_id`),
  CONSTRAINT `role_has_permissions_permission_id_foreign` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `role_has_permissions_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `roles` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `guard_name` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `roles_name_guard_name_unique` (`name`,`guard_name`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `rubricas` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `evento_id` bigint(20) unsigned DEFAULT NULL,
  `modalidad` enum('Propuesta o idea de investigación','Investigación en curso','Investigación terminada','Ideas de negocio','Plan de negocio','Empresa puesta en marcha','Proyecto de desarrollo tecnológico e innovación') DEFAULT NULL,
  `nombre` varchar(255) NOT NULL,
  `descripcion` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `rubricas_evento_id_foreign` (`evento_id`),
  CONSTRAINT `rubricas_evento_id_foreign` FOREIGN KEY (`evento_id`) REFERENCES `eventos` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `semillero_user` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `semillero_id` bigint(20) unsigned NOT NULL,
  `rol_en_semillero` varchar(255) NOT NULL DEFAULT 'estudiante',
  `estado_solicitud` enum('pendiente','aprobado','rechazado') NOT NULL DEFAULT 'pendiente',
  `fecha` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `semillero_user_user_id_semillero_id_unique` (`user_id`,`semillero_id`),
  KEY `semillero_user_semillero_id_foreign` (`semillero_id`),
  CONSTRAINT `semillero_user_semillero_id_foreign` FOREIGN KEY (`semillero_id`) REFERENCES `semilleros` (`id`) ON DELETE CASCADE,
  CONSTRAINT `semillero_user_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `semilleros` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `nombre` varchar(255) NOT NULL,
  `descripcion` text NOT NULL,
  `linea_tematica` varchar(255) NOT NULL,
  `tutor_id` bigint(20) unsigned NOT NULL,
  `estado` enum('activo','inactivo') NOT NULL DEFAULT 'activo',
  `clave_acceso` varchar(255) DEFAULT NULL,
  `cupo_maximo` smallint(5) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `coordinador_id` bigint(20) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `semilleros_tutor_id_foreign` (`tutor_id`),
  KEY `semilleros_coordinador_id_foreign` (`coordinador_id`),
  CONSTRAINT `semilleros_coordinador_id_foreign` FOREIGN KEY (`coordinador_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `semilleros_tutor_id_foreign` FOREIGN KEY (`tutor_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `sessions` (
  `id` varchar(255) NOT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `payload` longtext NOT NULL,
  `last_activity` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `sessions_user_id_index` (`user_id`),
  KEY `sessions_last_activity_index` (`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `users` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `avatar_path` varchar(500) DEFAULT NULL,
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `remember_token` varchar(100) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `role` varchar(255) NOT NULL DEFAULT 'Estudiante',
  `rol_id` bigint(20) unsigned DEFAULT NULL,
  `estado` enum('activo','inactivo') NOT NULL DEFAULT 'activo',
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_email_unique` (`email`),
  KEY `users_rol_id_foreign` (`rol_id`),
  CONSTRAINT `users_rol_id_foreign` FOREIGN KEY (`rol_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `versiones_proyecto` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `proyecto_id` bigint(20) unsigned NOT NULL,
  `archivo` varchar(255) NOT NULL,
  `comentario` text DEFAULT NULL,
  `creado_por` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `versiones_proyecto_creado_por_foreign` (`creado_por`),
  KEY `versiones_proyecto_proyecto_id_created_at_index` (`proyecto_id`,`created_at`),
  CONSTRAINT `versiones_proyecto_creado_por_foreign` FOREIGN KEY (`creado_por`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `versiones_proyecto_proyecto_id_foreign` FOREIGN KEY (`proyecto_id`) REFERENCES `proyectos` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
