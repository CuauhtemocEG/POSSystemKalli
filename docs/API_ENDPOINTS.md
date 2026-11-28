# API Endpoints - POSSystemKalli v1

Base URL: `http://localhost/api/v1`

## Autenticación

Todos los endpoints requieren autenticación (excepto `/users/login`).

**Métodos soportados:**
1. **Session-based:** Cookie `PHPSESSID` con `user_id` en `$_SESSION`
2. **JWT Bearer Token:** Header `Authorization: Bearer {token}`

**Headers requeridos:**
```
Content-Type: application/json
Authorization: Bearer eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9...
```

---

## Usuarios (UserController)

### POST /users/login
Autenticar usuario

**Request:**
```json
{
  "username": "admin",
  "password": "password123"
}
```

**Response (200):**
```json
{
  "success": true,
  "data": {
    "user_id": 1,
    "username": "admin",
    "role": "admin",
    "token": "eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9..."
  },
  "message": "Login exitoso",
  "timestamp": 1234567890
}
```

**Errores:**
- 401: Credenciales inválidas

---

### POST /users/logout
Cerrar sesión

**Request:** (sin cuerpo)

**Response (200):**
```json
{
  "success": true,
  "message": "Logout exitoso",
  "timestamp": 1234567890
}
```

---

### GET /users
Listar todos los usuarios

**Query Parameters:**
- `page=1` - Número de página
- `per_page=20` - Resultados por página
- `role=admin` - Filtrar por rol
- `search=juan` - Buscar por nombre/email

**Response (200):**
```json
{
  "success": true,
  "data": {
    "users": [
      {
        "id": 1,
        "username": "admin",
        "email": "admin@example.com",
        "role": "admin",
        "status": "active",
        "created_at": "2024-01-01T10:00:00Z"
      }
    ],
    "pagination": {
      "total": 50,
      "page": 1,
      "per_page": 20,
      "total_pages": 3
    }
  },
  "timestamp": 1234567890
}
```

---

### POST /users
Crear nuevo usuario (admin solo)

**Request:**
```json
{
  "username": "cajero1",
  "email": "cajero1@example.com",
  "password": "secure123",
  "role": "cashier",
  "permissions": ["ver_ordenes", "crear_ordenes"]
}
```

**Response (201):**
```json
{
  "success": true,
  "data": {
    "id": 5,
    "username": "cajero1",
    "email": "cajero1@example.com",
    "role": "cashier"
  },
  "message": "Usuario creado",
  "timestamp": 1234567890
}
```

---

### GET /users/:id
Obtener datos de un usuario

**Response (200):**
```json
{
  "success": true,
  "data": {
    "id": 1,
    "username": "admin",
    "email": "admin@example.com",
    "role": "admin",
    "permissions": ["*"],
    "created_at": "2024-01-01T10:00:00Z",
    "last_login": "2024-01-15T15:30:00Z"
  },
  "timestamp": 1234567890
}
```

---

### PUT /users/:id
Actualizar usuario

**Request:**
```json
{
  "email": "nuevo@example.com",
  "role": "supervisor",
  "permissions": ["ver_ordenes", "ver_reportes"]
}
```

**Response (200):**
```json
{
  "success": true,
  "data": {
    "id": 1,
    "username": "admin",
    "email": "nuevo@example.com",
    "role": "supervisor"
  },
  "message": "Usuario actualizado",
  "timestamp": 1234567890
}
```

---

### DELETE /users/:id
Eliminar usuario

**Response (200):**
```json
{
  "success": true,
  "message": "Usuario eliminado",
  "timestamp": 1234567890
}
```

---

### POST /users/:id/change-password
Cambiar contraseña

**Request:**
```json
{
  "current_password": "old123",
  "new_password": "new456",
  "new_password_confirm": "new456"
}
```

**Response (200):**
```json
{
  "success": true,
  "message": "Contraseña actualizada",
  "timestamp": 1234567890
}
```

---

### GET /users/:id/permissions
Obtener permisos de usuario

**Response (200):**
```json
{
  "success": true,
  "data": {
    "user_id": 1,
    "role": "admin",
    "permissions": {
      "ordenes": ["ver", "crear", "editar", "eliminar"],
      "mesas": ["ver", "crear", "editar"],
      "productos": ["ver", "crear", "editar", "eliminar"],
      "reportes": ["ver"],
      "usuarios": ["ver", "crear", "editar", "eliminar"]
    }
  },
  "timestamp": 1234567890
}
```

---

## Órdenes (OrderController)

### POST /orders
Crear nueva orden

**Request:**
```json
{
  "table_id": 5,
  "notes": "Sin cebolla",
  "items": [
    {
      "product_id": 12,
      "quantity": 2,
      "special_instructions": "Al punto"
    },
    {
      "product_id": 8,
      "quantity": 1
    }
  ]
}
```

**Response (201):**
```json
{
  "success": true,
  "data": {
    "order_id": 456,
    "table_id": 5,
    "status": "pending",
    "total": 150.00,
    "created_at": "2024-01-15T14:30:00Z"
  },
  "message": "Orden creada",
  "timestamp": 1234567890
}
```

---

### GET /orders
Listar órdenes

**Query Parameters:**
- `status=pending` - Filtrar por estado (pending, in_progress, completed, cancelled)
- `table_id=5` - Filtrar por mesa
- `page=1` - Número de página
- `per_page=20` - Resultados por página

**Response (200):**
```json
{
  "success": true,
  "data": {
    "orders": [
      {
        "id": 456,
        "table_id": 5,
        "status": "pending",
        "total": 150.00,
        "items_count": 3,
        "created_at": "2024-01-15T14:30:00Z"
      }
    ],
    "pagination": {
      "total": 23,
      "page": 1,
      "per_page": 20
    }
  },
  "timestamp": 1234567890
}
```

---

### GET /orders/:id
Obtener detalles de orden

**Response (200):**
```json
{
  "success": true,
  "data": {
    "id": 456,
    "table_id": 5,
    "status": "pending",
    "subtotal": 140.00,
    "tax": 10.00,
    "total": 150.00,
    "created_at": "2024-01-15T14:30:00Z",
    "items": [
      {
        "id": 1200,
        "product_id": 12,
        "product_name": "Hamburguesa",
        "quantity": 2,
        "unit_price": 50.00,
        "subtotal": 100.00,
        "status": "in_kitchen",
        "special_instructions": "Al punto"
      },
      {
        "id": 1201,
        "product_id": 8,
        "product_name": "Agua",
        "quantity": 1,
        "unit_price": 40.00,
        "subtotal": 40.00,
        "status": "ready"
      }
    ]
  },
  "timestamp": 1234567890
}
```

---

### POST /orders/:id/products
Agregar producto a orden

**Request:**
```json
{
  "product_id": 15,
  "quantity": 1,
  "special_instructions": "Sin queso"
}
```

**Response (201):**
```json
{
  "success": true,
  "data": {
    "item_id": 1202,
    "product_id": 15,
    "quantity": 1
  },
  "message": "Producto agregado",
  "timestamp": 1234567890
}
```

---

### DELETE /orders/:id/products/:product_id
Remover producto de orden

**Response (200):**
```json
{
  "success": true,
  "message": "Producto removido",
  "timestamp": 1234567890
}
```

---

### POST /orders/:id/close
Cerrar orden (generar cuenta)

**Request:**
```json
{
  "payment_method": "cash",
  "notes": "Gracias por su visita"
}
```

**Response (200):**
```json
{
  "success": true,
  "data": {
    "order_id": 456,
    "status": "completed",
    "total": 150.00,
    "payment_method": "cash",
    "receipt_number": "REC-001-456"
  },
  "message": "Orden cerrada",
  "timestamp": 1234567890
}
```

---

### POST /orders/:id/cancel
Cancelar orden

**Request:**
```json
{
  "reason": "Cliente cambió de opinión"
}
```

**Response (200):**
```json
{
  "success": true,
  "message": "Orden cancelada",
  "timestamp": 1234567890
}
```

---

## Mesas (TableController)

### GET /tables
Listar mesas

**Query Parameters:**
- `status=available` - Filtrar por estado (available, occupied, reserved, dirty)
- `section=1` - Filtrar por sección

**Response (200):**
```json
{
  "success": true,
  "data": {
    "tables": [
      {
        "id": 1,
        "number": "1",
        "section": "Main",
        "capacity": 4,
        "status": "available",
        "current_order_id": null
      },
      {
        "id": 5,
        "number": "5",
        "section": "Main",
        "capacity": 2,
        "status": "occupied",
        "current_order_id": 456
      }
    ]
  },
  "timestamp": 1234567890
}
```

---

### POST /tables
Crear nueva mesa

**Request:**
```json
{
  "number": "10",
  "section": "Terraza",
  "capacity": 6
}
```

**Response (201):**
```json
{
  "success": true,
  "data": {
    "id": 25,
    "number": "10",
    "section": "Terraza",
    "capacity": 6,
    "status": "available"
  },
  "message": "Mesa creada",
  "timestamp": 1234567890
}
```

---

### GET /tables/:id
Obtener datos de mesa

**Response (200):**
```json
{
  "success": true,
  "data": {
    "id": 5,
    "number": "5",
    "section": "Main",
    "capacity": 2,
    "status": "occupied",
    "current_order_id": 456,
    "current_order": {
      "id": 456,
      "total": 150.00,
      "created_at": "2024-01-15T14:30:00Z"
    }
  },
  "timestamp": 1234567890
}
```

---

### PUT /tables/:id
Actualizar mesa

**Request:**
```json
{
  "number": "5B",
  "capacity": 4,
  "section": "Main"
}
```

**Response (200):**
```json
{
  "success": true,
  "data": {
    "id": 5,
    "number": "5B",
    "capacity": 4
  },
  "message": "Mesa actualizada",
  "timestamp": 1234567890
}
```

---

### DELETE /tables/:id
Eliminar mesa

**Response (200):**
```json
{
  "success": true,
  "message": "Mesa eliminada",
  "timestamp": 1234567890
}
```

---

### GET /tables/:id/status
Obtener estado actual de mesa

**Response (200):**
```json
{
  "success": true,
  "data": {
    "table_id": 5,
    "status": "occupied",
    "current_order_id": 456,
    "order_items_count": 3,
    "total_time": 45,
    "last_updated": "2024-01-15T15:00:00Z"
  },
  "timestamp": 1234567890
}
```

---

### POST /tables/:id/assign-order
Asignar orden a mesa

**Request:**
```json
{
  "order_id": 456
}
```

**Response (200):**
```json
{
  "success": true,
  "message": "Orden asignada a mesa",
  "timestamp": 1234567890
}
```

---

## Productos (ProductController)

### GET /products
Listar productos

**Query Parameters:**
- `category_id=5` - Filtrar por categoría
- `available=true` - Solo productos disponibles
- `page=1` - Número de página
- `per_page=20` - Resultados por página

**Response (200):**
```json
{
  "success": true,
  "data": {
    "products": [
      {
        "id": 12,
        "name": "Hamburguesa Clásica",
        "description": "Carne de res, queso, lechuga, tomate",
        "category_id": 1,
        "category_name": "Platos Principales",
        "price": 50.00,
        "cost": 20.00,
        "available": true,
        "image": "/images/products/hamburguesa.jpg"
      }
    ],
    "pagination": {
      "total": 125,
      "page": 1,
      "per_page": 20
    }
  },
  "timestamp": 1234567890
}
```

---

### POST /products
Crear producto (admin solo)

**Request:**
```json
{
  "name": "Pizza Margherita",
  "description": "Masa, tomate, queso, orégano",
  "category_id": 1,
  "price": 80.00,
  "cost": 30.00,
  "available": true
}
```

**Response (201):**
```json
{
  "success": true,
  "data": {
    "id": 150,
    "name": "Pizza Margherita",
    "price": 80.00
  },
  "message": "Producto creado",
  "timestamp": 1234567890
}
```

---

### GET /products/:id
Obtener detalles de producto

**Response (200):**
```json
{
  "success": true,
  "data": {
    "id": 12,
    "name": "Hamburguesa Clásica",
    "description": "Carne de res, queso, lechuga, tomate",
    "category_id": 1,
    "category_name": "Platos Principales",
    "price": 50.00,
    "cost": 20.00,
    "available": true,
    "preparation_time": 15,
    "image": "/images/products/hamburguesa.jpg",
    "created_at": "2024-01-01T10:00:00Z"
  },
  "timestamp": 1234567890
}
```

---

### PUT /products/:id
Actualizar producto

**Request:**
```json
{
  "price": 55.00,
  "available": true,
  "description": "Nueva descripción"
}
```

**Response (200):**
```json
{
  "success": true,
  "data": {
    "id": 12,
    "name": "Hamburguesa Clásica",
    "price": 55.00
  },
  "message": "Producto actualizado",
  "timestamp": 1234567890
}
```

---

### DELETE /products/:id
Eliminar producto

**Response (200):**
```json
{
  "success": true,
  "message": "Producto eliminado",
  "timestamp": 1234567890
}
```

---

### GET /products/search?q=hamburguesa
Buscar productos

**Response (200):**
```json
{
  "success": true,
  "data": {
    "results": [
      {
        "id": 12,
        "name": "Hamburguesa Clásica",
        "price": 50.00,
        "category": "Platos Principales"
      },
      {
        "id": 13,
        "name": "Hamburguesa Doble",
        "price": 75.00,
        "category": "Platos Principales"
      }
    ]
  },
  "timestamp": 1234567890
}
```

---

### GET /products/categories
Listar categorías

**Response (200):**
```json
{
  "success": true,
  "data": {
    "categories": [
      {
        "id": 1,
        "name": "Platos Principales",
        "description": "Comidas completas",
        "product_count": 25
      },
      {
        "id": 2,
        "name": "Bebidas",
        "description": "Bebidas frías y calientes",
        "product_count": 15
      }
    ]
  },
  "timestamp": 1234567890
}
```

---

## Cocina (KitchenController)

### GET /kitchen/orders
Obtener órdenes pendientes de cocina

**Response (200):**
```json
{
  "success": true,
  "data": {
    "orders": [
      {
        "order_id": 456,
        "table_number": "5",
        "items": [
          {
            "id": 1200,
            "product_name": "Hamburguesa",
            "quantity": 2,
            "status": "in_progress",
            "special_instructions": "Al punto",
            "created_at": "2024-01-15T14:30:00Z"
          }
        ]
      }
    ]
  },
  "timestamp": 1234567890
}
```

---

### POST /kitchen/:product_id/ready
Marcar producto como listo

**Request:**
```json
{
  "order_id": 456
}
```

**Response (200):**
```json
{
  "success": true,
  "message": "Producto marcado como listo",
  "timestamp": 1234567890
}
```

---

### POST /kitchen/:product_id/cancel
Cancelar producto en preparación

**Request:**
```json
{
  "order_id": 456,
  "reason": "Producto fuera de stock"
}
```

**Response (200):**
```json
{
  "success": true,
  "message": "Producto cancelado",
  "timestamp": 1234567890
}
```

---

### GET /kitchen/bar-orders
Obtener órdenes pendientes de barra

**Response:** Similar a /kitchen/orders

---

### GET /kitchen/breakfast-orders
Obtener órdenes pendientes de desayunos

**Response:** Similar a /kitchen/orders

---

## Impresoras (PrinterController)

### POST /printer/order
Imprimir orden

**Request:**
```json
{
  "order_id": 456,
  "copies": 1
}
```

**Response (200):**
```json
{
  "success": true,
  "message": "Orden impresa",
  "timestamp": 1234567890
}
```

---

### POST /printer/kitchen
Imprimir comanda de cocina

**Request:**
```json
{
  "order_id": 456,
  "section": "kitchen"
}
```

**Response (200):**
```json
{
  "success": true,
  "message": "Comanda impresa",
  "timestamp": 1234567890
}
```

---

### GET /printer/config
Obtener configuración de impresora

**Response (200):**
```json
{
  "success": true,
  "data": {
    "enabled": true,
    "device": "/dev/lp0",
    "encoding": "UTF-8",
    "columns": 42,
    "paper_width_mm": 80
  },
  "timestamp": 1234567890
}
```

---

### PUT /printer/config
Actualizar configuración de impresora (admin solo)

**Request:**
```json
{
  "device": "/dev/lp0",
  "encoding": "UTF-8",
  "columns": 42
}
```

**Response (200):**
```json
{
  "success": true,
  "message": "Configuración actualizada",
  "timestamp": 1234567890
}
```

---

## Promociones (PromotionController)

### GET /promotions
Listar promociones

**Query Parameters:**
- `active=true` - Solo promociones activas
- `type=discount` - Filtrar por tipo (discount, buy_get, bundled_offer)

**Response (200):**
```json
{
  "success": true,
  "data": {
    "promotions": [
      {
        "id": 1,
        "name": "Happy Hour",
        "description": "20% descuento en bebidas",
        "type": "discount",
        "discount_percent": 20,
        "active": true,
        "valid_from": "2024-01-15T14:00:00Z",
        "valid_to": "2024-01-15T18:00:00Z"
      }
    ]
  },
  "timestamp": 1234567890
}
```

---

### POST /promotions
Crear promoción (admin solo)

**Request:**
```json
{
  "name": "Happy Hour",
  "description": "20% descuento en bebidas",
  "type": "discount",
  "discount_percent": 20,
  "valid_from": "2024-01-15T14:00:00Z",
  "valid_to": "2024-01-15T18:00:00Z",
  "applicable_products": [8, 9, 10]
}
```

**Response (201):**
```json
{
  "success": true,
  "data": {
    "id": 10,
    "name": "Happy Hour"
  },
  "message": "Promoción creada",
  "timestamp": 1234567890
}
```

---

### PUT /promotions/:id
Actualizar promoción

**Response:** Similar a POST

---

### DELETE /promotions/:id
Eliminar promoción

**Response (200):**
```json
{
  "success": true,
  "message": "Promoción eliminada",
  "timestamp": 1234567890
}
```

---

### POST /promotions/:id/apply
Aplicar promoción a orden

**Request:**
```json
{
  "order_id": 456
}
```

**Response (200):**
```json
{
  "success": true,
  "data": {
    "order_id": 456,
    "promotion_id": 1,
    "discount_amount": 30.00,
    "new_total": 120.00
  },
  "message": "Promoción aplicada",
  "timestamp": 1234567890
}
```

---

## Reportes (ReportController)

### GET /reports/sales
Reporte de ventas

**Query Parameters:**
- `from=2024-01-01` - Fecha inicial (YYYY-MM-DD)
- `to=2024-01-31` - Fecha final (YYYY-MM-DD)
- `group_by=day` - Agrupar por: day, week, month

**Response (200):**
```json
{
  "success": true,
  "data": {
    "period": {
      "from": "2024-01-01",
      "to": "2024-01-31"
    },
    "summary": {
      "total_orders": 450,
      "total_revenue": 25000.00,
      "average_order": 55.56,
      "total_tax": 2000.00
    },
    "daily": [
      {
        "date": "2024-01-01",
        "orders": 15,
        "revenue": 850.00,
        "tax": 68.00
      }
    ]
  },
  "timestamp": 1234567890
}
```

---

### GET /reports/products
Reporte de productos más vendidos

**Query Parameters:**
- `from=2024-01-01` - Fecha inicial
- `to=2024-01-31` - Fecha final
- `limit=10` - Top N productos

**Response (200):**
```json
{
  "success": true,
  "data": {
    "top_products": [
      {
        "product_id": 12,
        "product_name": "Hamburguesa Clásica",
        "quantity_sold": 85,
        "revenue": 4250.00,
        "profit": 2210.00
      }
    ]
  },
  "timestamp": 1234567890
}
```

---

### GET /reports/summary
Resumen general del negocio (hoy)

**Response (200):**
```json
{
  "success": true,
  "data": {
    "date": "2024-01-15",
    "orders_today": 24,
    "revenue_today": 1250.00,
    "open_orders": 3,
    "pending_kitchen_items": 7,
    "top_product": {
      "name": "Hamburguesa Clásica",
      "quantity": 12
    }
  },
  "timestamp": 1234567890
}
```

---

## Configuración (SettingsController)

### GET /settings
Listar todas las configuraciones

**Response (200):**
```json
{
  "success": true,
  "data": {
    "settings": [
      {
        "key": "restaurant_name",
        "value": "Mi Restaurante",
        "description": "Nombre del restaurante",
        "type": "string"
      },
      {
        "key": "tax_rate",
        "value": "0.08",
        "description": "Tasa de impuestos",
        "type": "float"
      }
    ]
  },
  "timestamp": 1234567890
}
```

---

### GET /settings/:key
Obtener valor de configuración

**Response (200):**
```json
{
  "success": true,
  "data": {
    "key": "restaurant_name",
    "value": "Mi Restaurante",
    "type": "string"
  },
  "timestamp": 1234567890
}
```

---

### PUT /settings/:key
Actualizar configuración (admin solo)

**Request:**
```json
{
  "value": "Nuevo Nombre"
}
```

**Response (200):**
```json
{
  "success": true,
  "data": {
    "key": "restaurant_name",
    "value": "Nuevo Nombre"
  },
  "message": "Configuración actualizada",
  "timestamp": 1234567890
}
```

---

### POST /settings/test
Probar conexión (ej: conexión a impresora)

**Request:**
```json
{
  "test_type": "printer",
  "device": "/dev/lp0"
}
```

**Response (200):**
```json
{
  "success": true,
  "data": {
    "test_type": "printer",
    "result": "connected",
    "message": "Impresora disponible"
  },
  "timestamp": 1234567890
}
```

---

## Códigos de Error Estándar

| Código | Significado | Ejemplo |
|--------|-------------|---------|
| 200 | OK | Solicitud exitosa |
| 201 | Created | Recurso creado |
| 400 | Bad Request | Parámetros inválidos |
| 401 | Unauthorized | No autenticado |
| 403 | Forbidden | Permiso denegado |
| 404 | Not Found | Recurso no encontrado |
| 405 | Method Not Allowed | Método HTTP no permitido |
| 422 | Unprocessable Entity | Validación fallida |
| 500 | Internal Server Error | Error del servidor |

---

## Autenticación JWT

**Generar Token:**
```
POST /users/login
{ "username": "...", "password": "..." }
Response: { "token": "eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9..." }
```

**Usar Token:**
```
Authorization: Bearer eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9...
```

**Payload Ejemplo:**
```json
{
  "iss": "POSSystemKalli",
  "sub": "1",
  "user_id": 1,
  "username": "admin",
  "role": "admin",
  "iat": 1234567890,
  "exp": 1234571490
}
```

---

## Rate Limiting

Por implementar. Configuración sugerida:
- API requests: 100 requests por minuto por IP
- Login attempts: 5 intentos por 15 minutos

---

## Versionamiento

Versión actual: **v1**

Futuras versiones estarán disponibles en:
- `/api/v2/` (cuando sea lanzada)
- `/api/v3/` (cuando sea lanzada)

La versión v1 se mantendrá por al menos 2 años después del lanzamiento de v2.

---

**Última actualización:** 2024
**Versión:** 1.0
