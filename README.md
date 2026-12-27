# GESIFAR - Sistema de Gestión de Farmacia Hospitalaria

Sistema integral de gestión para farmacias hospitalarias desarrollado en PHP y MySQL.

## 🎯 Objetivo

Proyecto final para la carrera de Analista de Sistemas - Gestión de inventario y dispensación de medicamentos en entorno hospitalario.

## 🛠️ Tecnologías

- **Frontend**: HTML5, CSS3, JavaScript
- **Backend**: PHP
- **Base de datos**: MySQL
- **Servidor**: Apache (Raspberry) / Laragon (para pruebas de implementaciones)

## 📋 Funcionalidades Principales

- Gestión de inventario de medicamentos
- Control de stock y vencimientos
- Registro de recetas médicas
- Dispensación de medicamentos
- Reportes y estadísticas
- Sistema de usuarios y permisos

## 🚀 Estado del Proyecto

**En desarrollo activo** - 

## 📝 Instalación

La guía completa, paso a paso, para servidores LAMP (Linux) y WAMP (Windows) está en
**`docs/GESIFAR_Manual_de_instalacion.docx`**.

Resumen:
```bash
# Clonar el repositorio
git clone https://github.com/yavmedina/gesifar.git

# Copiar la carpeta gesifar a la raíz pública del servidor (debe llamarse "gesifar")

# Crear una base vacía (utf8mb4_unicode_ci) e importar sql/instalacion.sql
# Usuario inicial: admin / Gesifar.2027  (cambiar la contraseña en el primer ingreso)

# Configurar archivo de conexión
# Copiar config/database.example.php a config/database.php
# Editar credenciales de base de datos
```

## 👤 Autor

-Javier Medina - Técnico IT & Estudiante de Analista de Sistemas


## 📄 Licencia

Este proyecto es de uso académico.