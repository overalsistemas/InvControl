<?php

//  CONFIGURACIÓN
define('DB_HOST', 'localhost');
define('DB_NAME', 'inventario');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// ── Detectar si PhpSpreadsheet está disponible ──
$XLSX_IMPORT = file_exists(__DIR__ . '/vendor/autoload.php');
if ($XLSX_IMPORT)
    require_once __DIR__ . '/vendor/autoload.php';

//  CONEXIÓN PDO
function getDB(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
        $opts = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ];
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $opts);
    }
    return $pdo;
}

//  MODELOS

class ProductoModel
{
    private PDO $db;
    public function __construct()
    {
        $this->db = getDB();
    }

    public function listar(array $f = []): array
    {
        $where = ['p.activo = 1'];
        $params = [];
        if (!empty($f['buscar'])) {
            $where[] = '(p.nombre LIKE :b OR p.codigo LIKE :b)';
            $params['b'] = '%' . $f['buscar'] . '%';
        }
        if (!empty($f['categoria_id'])) {
            $where[] = 'p.categoria_id = :cat';
            $params['cat'] = $f['categoria_id'];
        }
        if (!empty($f['area_id'])) {
            $where[] = 'p.area_id = :area';
            $params['area'] = $f['area_id'];
        }
        if (!empty($f['stock_bajo'])) {
            $where[] = 'p.stock <= p.stock_minimo';
        }
        $sql = "SELECT p.*, c.nombre AS categoria, a.nombre AS area_nombre
                FROM productos p
                LEFT JOIN categorias c ON c.id=p.categoria_id
                LEFT JOIN areas a      ON a.id=p.area_id
                WHERE " . implode(' AND ', $where) . " ORDER BY p.nombre ASC";
        $s = $this->db->prepare($sql);
        $s->execute($params);
        return $s->fetchAll();
    }

    public function obtener(int $id): ?array
    {
        $s = $this->db->prepare("SELECT * FROM productos WHERE id=:id LIMIT 1");
        $s->execute(['id' => $id]);
        return $s->fetch() ?: null;
    }

    public function crear(array $d): int
    {
        $s = $this->db->prepare(
            "INSERT INTO productos (codigo,nombre,descripcion,categoria_id,stock,stock_minimo,ubicacion,area_id)
             VALUES (:codigo,:nombre,:descripcion,:categoria_id,:stock,:stock_minimo,:ubicacion,:area_id)"
        );
        $s->execute($d);
        return (int) $this->db->lastInsertId();
    }

    public function actualizar(int $id, array $d): bool
    {
        $s = $this->db->prepare(
            "UPDATE productos SET codigo=:codigo,nombre=:nombre,descripcion=:descripcion,
             categoria_id=:categoria_id,stock=:stock,stock_minimo=:stock_minimo,
             ubicacion=:ubicacion,area_id=:area_id WHERE id=:id"
        );
        $d['id'] = $id;
        return $s->execute($d);
    }

    public function eliminar(int $id): bool
    {
        $s = $this->db->prepare("UPDATE productos SET activo=0 WHERE id=:id");
        return $s->execute(['id' => $id]);
    }

    public function estadisticas(): array
    {
        return $this->db->query(
            "SELECT COUNT(*) AS total, SUM(stock) AS stock_total,
                    SUM(CASE WHEN stock<=stock_minimo THEN 1 ELSE 0 END) AS bajo_stock
             FROM productos WHERE activo=1"
        )->fetch();
    }

    // ── Importar desde array de filas (CSV/Excel ya parseado) ──
    public function importar(array $filas, string $modo = 'omitir'): array
    {
        $db = $this->db;
        $ok = $err = $omitidos = 0;
        foreach ($filas as $fila) {
            $codigo = trim($fila['codigo'] ?? '');
            $nombre = trim($fila['nombre'] ?? '');
            if (!$codigo || !$nombre) {
                $err++;
                continue;
            }

            // Verificar si ya existe
            $chk = $db->prepare("SELECT id FROM productos WHERE codigo=:c LIMIT 1");
            $chk->execute(['c' => $codigo]);
            $existe = $chk->fetchColumn();

            if ($existe && $modo === 'omitir') {
                $omitidos++;
                continue;
            }

            $datos = [
                'codigo' => $codigo,
                'nombre' => $nombre,
                'descripcion' => trim($fila['descripcion'] ?? ''),
                'categoria_id' => null,
                'stock' => max(0, (int) ($fila['stock'] ?? 0)),
                'stock_minimo' => max(0, (int) ($fila['stock_minimo'] ?? 5)),
                'ubicacion' => trim($fila['ubicacion'] ?? ''),
                'area_id' => null,
            ];

            if ($existe && $modo === 'actualizar') {
                $this->actualizar((int) $existe, $datos);
            } else {
                try {
                    $this->crear($datos);
                    $ok++;
                } catch (\Exception $e) {
                    $err++;
                }
            }
            if (!$existe)
                $ok++;
        }
        return ['ok' => $ok, 'err' => $err, 'omitidos' => $omitidos];
    }
}

class UsuarioModel
{
    private PDO $db;
    public function __construct()
    {
        $this->db = getDB();
    }

    public function listar(): array
    {
        return $this->db->query(
            "SELECT u.*, a.nombre AS area_nombre
             FROM usuarios u LEFT JOIN areas a ON a.id=u.area_id
             WHERE u.activo=1 ORDER BY u.nombre"
        )->fetchAll();
    }
    public function obtener(int $id): ?array
    {
        $s = $this->db->prepare("SELECT * FROM usuarios WHERE id=:id LIMIT 1");
        $s->execute(['id' => $id]);
        return $s->fetch() ?: null;
    }
    public function crear(array $d): int
    {
        $s = $this->db->prepare("INSERT INTO usuarios (nombre,email,rol,area_id) VALUES (:nombre,:email,:rol,:area_id)");
        $s->execute($d);
        return (int) $this->db->lastInsertId();
    }
    public function actualizar(int $id, array $d): bool
    {
        $s = $this->db->prepare("UPDATE usuarios SET nombre=:nombre,email=:email,rol=:rol,area_id=:area_id WHERE id=:id");
        $d['id'] = $id;
        return $s->execute($d);
    }
    public function eliminar(int $id): bool
    {
        $s = $this->db->prepare("UPDATE usuarios SET activo=0 WHERE id=:id");
        return $s->execute(['id' => $id]);
    }
    public function reporteDeArea(int $areaId): array
    {
        $db = $this->db;
        $sP = $db->prepare("SELECT p.codigo,p.nombre,p.stock,p.stock_minimo,p.ubicacion,
                           c.nombre AS categoria,
                           CASE WHEN p.stock=0 THEN 'Sin stock'
                                WHEN p.stock<=p.stock_minimo THEN 'Stock bajo'
                                ELSE 'OK' END AS estado
                          FROM productos p LEFT JOIN categorias c ON c.id=p.categoria_id
                          WHERE p.area_id=:aid AND p.activo=1 ORDER BY p.nombre");
        $sP->execute(['aid' => $areaId]);
        $productos = $sP->fetchAll();
        $sR = $db->prepare("SELECT COUNT(*) AS total,SUM(stock) AS unidades,
                           SUM(CASE WHEN stock<=stock_minimo THEN 1 ELSE 0 END) AS alertas
                          FROM productos WHERE area_id=:aid AND activo=1");
        $sR->execute(['aid' => $areaId]);
        $resumen = $sR->fetch();
        $sU = $db->prepare("SELECT nombre,email,rol FROM usuarios WHERE area_id=:aid AND activo=1");
        $sU->execute(['aid' => $areaId]);
        $equipo = $sU->fetchAll();
        return compact('productos', 'resumen', 'equipo');
    }
    public function reporteGeneral(): array
    {
        $db = $this->db;
        $areas = $db->query("SELECT * FROM areas ORDER BY nombre")->fetchAll();
        $resultado = [];
        foreach ($areas as $area) {
            $s = $db->prepare("SELECT COUNT(*) AS total,SUM(stock) AS unidades,
                              SUM(CASE WHEN stock<=stock_minimo THEN 1 ELSE 0 END) AS alertas
                             FROM productos WHERE area_id=:aid AND activo=1");
            $s->execute(['aid' => $area['id']]);
            $resultado[] = array_merge($area, $s->fetch());
        }
        return $resultado;
    }
}

class AuxModel
{
    private PDO $db;
    public function __construct()
    {
        $this->db = getDB();
    }
    public function categorias(): array
    {
        return $this->db->query("SELECT * FROM categorias ORDER BY nombre")->fetchAll();
    }
    public function areas(): array
    {
        return $this->db->query("SELECT * FROM areas ORDER BY nombre")->fetchAll();
    }
}

// 
//  EXPORTADORES PHP (CSV y Excel XML sin librerías)
// 

/**
 * Exportar a CSV — descarga directa del servidor
 */
function exportarCSV(array $productos): void
{
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="inventario_' . date('Ymd_His') . '.csv"');
    header('Pragma: no-cache');
    echo "\xEF\xBB\xBF"; // BOM UTF-8 para Excel en Windows
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Código', 'Nombre', 'Descripción', 'Categoría', 'Stock', 'Stock Mínimo', 'Ubicación', 'Área', 'Estado'], ';');
    foreach ($productos as $p) {
        $estado = $p['stock'] == 0 ? 'Sin stock' : ($p['stock'] <= $p['stock_minimo'] ? 'Stock bajo' : 'OK');
        fputcsv($out, [
            $p['codigo'],
            $p['nombre'],
            $p['descripcion'] ?? '',
            $p['categoria'] ?? '',
            $p['stock'],
            $p['stock_minimo'],
            $p['ubicacion'] ?? '',
            $p['area_nombre'] ?? '',
            $estado
        ], ';');
    }
    fclose($out);
    exit;
}

/**
 * Exportar a Excel (.xlsx) con PhpSpreadsheet si disponible,
 * o a Excel XML 2003 si no — ambos abren en Excel sin instalar nada extra.
 */
function exportarExcel(array $productos, bool $xlsxAvailable): void
{
    $filename = 'inventario_' . date('Ymd_His');

    if ($xlsxAvailable) {
        // ── PhpSpreadsheet ──
        $ss = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $ws = $ss->getActiveSheet();
        $ws->setTitle('Inventario');

        $heads = [
            'A' => 'Código',
            'B' => 'Nombre',
            'C' => 'Descripción',
            'D' => 'Categoría',
            'E' => 'Stock',
            'F' => 'Stock Mínimo',
            'G' => 'Ubicación',
            'H' => 'Área',
            'I' => 'Estado'
        ];
        foreach ($heads as $col => $label) {
            $ws->setCellValue($col . '1', $label);
            $ws->getStyle($col . '1')->getFont()->setBold(true);
            $ws->getStyle($col . '1')->getFill()
                ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                ->getStartColor()->setARGB('FF1A2B4A');
            $ws->getStyle($col . '1')->getFont()->getColor()->setARGB('FFFFFFFF');
        }
        $row = 2;
        foreach ($productos as $p) {
            $estado = $p['stock'] == 0 ? 'Sin stock' : ($p['stock'] <= $p['stock_minimo'] ? 'Stock bajo' : 'OK');
            $ws->fromArray([
                $p['codigo'],
                $p['nombre'],
                $p['descripcion'] ?? '',
                $p['categoria'] ?? '',
                (int) $p['stock'],
                (int) $p['stock_minimo'],
                $p['ubicacion'] ?? '',
                $p['area_nombre'] ?? '',
                $estado
            ], null, 'A' . $row++);
            // Colorear filas de alerta
            if ($p['stock'] == 0) {
                $ws->getStyle('A' . ($row - 1) . ':I' . ($row - 1))->getFill()
                    ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                    ->getStartColor()->setARGB('FFFFEBEE');
            } elseif ($p['stock'] <= $p['stock_minimo']) {
                $ws->getStyle('A' . ($row - 1) . ':I' . ($row - 1))->getFill()
                    ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                    ->getStartColor()->setARGB('FFFFF3E0');
            }
        }
        foreach (range('A', 'I') as $col)
            $ws->getColumnDimension($col)->setAutoSize(true);

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $filename . '.xlsx"');
        header('Cache-Control: max-age=0');
        $writer = \PhpOffice\PhpSpreadsheet\IOFactory::createWriter($ss, 'Xlsx');
        $writer->save('php://output');
        exit;
    }

    // ── Fallback: Excel XML 2003 (sin dependencias) ──
    header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '.xls"');
    header('Pragma: no-cache');
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    echo '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"
                   xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">
    <Styles>
      <Style ss:ID="h"><Font ss:Bold="1" ss:Color="#FFFFFF"/><Interior ss:Color="#1A2B4A" ss:Pattern="Solid"/></Style>
      <Style ss:ID="r"><Interior ss:Color="#FFEBEE" ss:Pattern="Solid"/></Style>
      <Style ss:ID="w"><Interior ss:Color="#FFF3E0" ss:Pattern="Solid"/></Style>
    </Styles>
    <Worksheet ss:Name="Inventario"><Table>';
    $cols = ['Código', 'Nombre', 'Descripción', 'Categoría', 'Stock', 'Stock Mínimo', 'Ubicación', 'Área', 'Estado'];
    echo '<Row>';
    foreach ($cols as $c)
        echo '<Cell ss:StyleID="h"><Data ss:Type="String">' . htmlspecialchars($c) . '</Data></Cell>';
    echo '</Row>';
    foreach ($productos as $p) {
        $estado = $p['stock'] == 0 ? 'Sin stock' : ($p['stock'] <= $p['stock_minimo'] ? 'Stock bajo' : 'OK');
        $style = $p['stock'] == 0 ? 'r' : ($p['stock'] <= $p['stock_minimo'] ? 'w' : '');
        $sid = $style ? ' ss:StyleID="' . $style . '"' : '';
        echo '<Row>';
        foreach ([
            $p['codigo'],
            $p['nombre'],
            $p['descripcion'] ?? '',
            $p['categoria'] ?? '',
            $p['stock'],
            $p['stock_minimo'],
            $p['ubicacion'] ?? '',
            $p['area_nombre'] ?? '',
            $estado
        ] as $v) {
            $t = is_numeric($v) ? 'Number' : 'String';
            echo '<Cell' . $sid . '><Data ss:Type="' . $t . '">' . htmlspecialchars((string) $v) . '</Data></Cell>';
        }
        echo '</Row>';
    }
    echo '</Table></Worksheet></Workbook>';
    exit;
}

/**
 * Parsear CSV importado → array de filas asociativas
 */
function parsearCSV(string $ruta): array
{
    $filas = [];
    $cabecera = null;
    if (($h = fopen($ruta, 'r')) === false)
        return [];
    while (($row = fgetcsv($h, 0, ';')) !== false) {
        if (!$cabecera) {
            // Normalizar cabecera: quitar BOM, lowercase, sin tildes
            $cabecera = array_map(function ($c) {
                $c = preg_replace('/^\xEF\xBB\xBF/', '', $c);
                return strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $c));
            }, $row);
            continue;
        }
        $fila = @array_combine($cabecera, $row);
        if ($fila)
            $filas[] = $fila;
    }
    fclose($h);
    return $filas;
}

/**
 * Parsear Excel (.xlsx) importado usando PhpSpreadsheet
 */
function parsearXLSX(string $ruta): array
{
    $filas = [];
    $cabecera = null;
    $ss = \PhpOffice\PhpSpreadsheet\IOFactory::load($ruta);
    $ws = $ss->getActiveSheet()->toArray(null, true, true, false);
    foreach ($ws as $row) {
        if (!$cabecera) {
            $cabecera = array_map(function ($c) {
                return strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', trim((string) $c)));
            }, $row);
            continue;
        }
        $fila = @array_combine($cabecera, $row);
        if ($fila)
            $filas[] = $fila;
    }
    return $filas;
}

// 
//  ROUTER / CONTROLADOR
// 
session_start();
$prodM = new ProductoModel();
$userM = new UsuarioModel();
$aux = new AuxModel();
$categorias = $aux->categorias();
$areas = $aux->areas();

$modulo = $_GET['modulo'] ?? 'inventario';
$accion = $_GET['accion'] ?? 'listar';
$mensaje = ['tipo' => '', 'texto' => ''];

// ── Exportaciones (antes de cualquier HTML) ────────────────────
if ($modulo === 'inventario' && $accion === 'exportar') {
    $filtros = [
        'buscar' => $_GET['buscar'] ?? '',
        'categoria_id' => $_GET['categoria_id'] ?? '',
        'area_id' => $_GET['area_id'] ?? '',
        'stock_bajo' => isset($_GET['stock_bajo'])
    ];
    $datos = $prodM->listar($filtros);
    switch ($_GET['formato'] ?? 'csv') {
        case 'csv':
            exportarCSV($datos);
        case 'excel':
            exportarExcel($datos, $XLSX_IMPORT);
        case 'pdf':   // PDF se genera en cliente con jsPDF; este caso no debería llegarse al servidor
    }
}

// ── Procesar POST ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $p = $_POST;
    try {
        switch ($p['_accion'] ?? '') {

            case 'prod_crear':
                $prodM->crear([
                    'codigo' => trim($p['codigo']),
                    'nombre' => trim($p['nombre']),
                    'descripcion' => trim($p['descripcion'] ?? ''),
                    'categoria_id' => $p['categoria_id'] ?: null,
                    'stock' => (int) $p['stock'],
                    'stock_minimo' => (int) $p['stock_minimo'],
                    'ubicacion' => trim($p['ubicacion'] ?? ''),
                    'area_id' => $p['area_id'] ?: null,
                ]);
                $_SESSION['msg'] = ['tipo' => 'success', 'texto' => '✓ Producto registrado correctamente.'];
                header('Location: ?modulo=inventario&accion=listar');
                exit;

            case 'prod_actualizar':
                $prodM->actualizar((int) $p['id'], [
                    'codigo' => trim($p['codigo']),
                    'nombre' => trim($p['nombre']),
                    'descripcion' => trim($p['descripcion'] ?? ''),
                    'categoria_id' => $p['categoria_id'] ?: null,
                    'stock' => (int) $p['stock'],
                    'stock_minimo' => (int) $p['stock_minimo'],
                    'ubicacion' => trim($p['ubicacion'] ?? ''),
                    'area_id' => $p['area_id'] ?: null,
                ]);
                $_SESSION['msg'] = ['tipo' => 'success', 'texto' => '✓ Producto actualizado.'];
                header('Location: ?modulo=inventario&accion=listar');
                exit;

            case 'prod_eliminar':
                $prodM->eliminar((int) $p['id']);
                $_SESSION['msg'] = ['tipo' => 'warning', 'texto' => '⚠ Producto desactivado del inventario.'];
                header('Location: ?modulo=inventario&accion=listar');
                exit;

            // ── Importar CSV / Excel ──
            case 'prod_importar':
                if (empty($_FILES['archivo']['tmp_name']))
                    throw new Exception('No se recibió ningún archivo.');
                $ext = strtolower(pathinfo($_FILES['archivo']['name'], PATHINFO_EXTENSION));
                $ruta = $_FILES['archivo']['tmp_name'];
                $modo = $p['modo_importar'] ?? 'omitir';

                if ($ext === 'csv') {
                    $filas = parsearCSV($ruta);
                } elseif (in_array($ext, ['xlsx', 'xls'])) {
                    if (!$XLSX_IMPORT)
                        throw new Exception('Para importar Excel instala PhpSpreadsheet (composer require phpoffice/phpspreadsheet). Por ahora usa CSV.');
                    $filas = parsearXLSX($ruta);
                } else {
                    throw new Exception('Formato no soportado. Usa CSV o Excel (.xlsx).');
                }

                if (empty($filas))
                    throw new Exception('El archivo está vacío o las columnas no coinciden con la plantilla.');
                $res = $prodM->importar($filas, $modo);
                $_SESSION['msg'] = [
                    'tipo' => 'success',
                    'texto' => "✓ Importación completa: {$res['ok']} creados, {$res['omitidos']} omitidos, {$res['err']} con error."
                ];
                header('Location: ?modulo=inventario&accion=listar');
                exit;

            case 'usr_crear':
                $userM->crear(['nombre' => trim($p['nombre']), 'email' => trim($p['email']), 'rol' => $p['rol'], 'area_id' => $p['area_id'] ?: null]);
                $_SESSION['msg'] = ['tipo' => 'success', 'texto' => '✓ Usuario creado correctamente.'];
                header('Location: ?modulo=usuarios&accion=listar');
                exit;

            case 'usr_actualizar':
                $userM->actualizar((int) $p['id'], ['nombre' => trim($p['nombre']), 'email' => trim($p['email']), 'rol' => $p['rol'], 'area_id' => $p['area_id'] ?: null]);
                $_SESSION['msg'] = ['tipo' => 'success', 'texto' => '✓ Usuario actualizado.'];
                header('Location: ?modulo=usuarios&accion=listar');
                exit;

            case 'usr_eliminar':
                $userM->eliminar((int) $p['id']);
                $_SESSION['msg'] = ['tipo' => 'warning', 'texto' => '⚠ Usuario desactivado.'];
                header('Location: ?modulo=usuarios&accion=listar');
                exit;
        }
    } catch (Exception $e) {
        $mensaje = ['tipo' => 'danger', 'texto' => 'Error: ' . $e->getMessage()];
    }
}

if (!empty($_SESSION['msg'])) {
    $mensaje = $_SESSION['msg'];
    unset($_SESSION['msg']);
}

// ── Cargar datos ───────────────────────────────────────────────
$productos = $usuarios = [];
$producto = $usuario = null;
$stats = [];
$reporte = [];

if ($modulo === 'inventario') {
    $filtros = [
        'buscar' => $_GET['buscar'] ?? '',
        'categoria_id' => $_GET['categoria_id'] ?? '',
        'area_id' => $_GET['area_id'] ?? '',
        'stock_bajo' => isset($_GET['stock_bajo'])
    ];
    $productos = $prodM->listar($filtros);
    $stats = $prodM->estadisticas();
    if ($accion === 'editar') {
        $producto = $prodM->obtener((int) ($_GET['id'] ?? 0));
        if (!$producto) {
            header('Location: ?modulo=inventario');
            exit;
        }
    }
}
if ($modulo === 'usuarios') {
    $usuarios = $userM->listar();
    if ($accion === 'editar') {
        $usuario = $userM->obtener((int) ($_GET['id'] ?? 0));
        if (!$usuario) {
            header('Location: ?modulo=usuarios');
            exit;
        }
    }
    if ($accion === 'reporte') {
        $areaId = (int) ($_GET['area_id'] ?? 0);
        $reporte = $areaId ? $userM->reporteDeArea($areaId) : ['general' => $userM->reporteGeneral()];
    }
}

// ── Parámetros de filtro para pasar a URLs de exportación ──────
$qs_filtros = http_build_query(array_filter([
    'buscar' => $_GET['buscar'] ?? '',
    'categoria_id' => $_GET['categoria_id'] ?? '',
    'area_id' => $_GET['area_id'] ?? '',
    'stock_bajo' => isset($_GET['stock_bajo']) ? '1' : '',
]));
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>InvControl</title>
    <link rel="stylesheet" href="https://maxcdn.bootstrapcdn.com/bootstrap/3.4.1/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://maxcdn.bootstrapcdn.com/font-awesome/4.7.0/css/font-awesome.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Exo+2:wght@400;600;700&family=Source+Code+Pro&display=swap"
        rel="stylesheet">
    <style>
        :root {
            --corp: #1a2b4a;
            --medio: #1e3a6e;
            --claro: #2c5282;
            --acento: #e6a817;
            --fondo: #f0f3f8;
            --borde: #c8d6e8;
            --verde: #27ae60;
            --rojo: #e74c3c;
            --naranja: #f39c12;
        }

        * {
            box-sizing: border-box
        }

        body {
            font-family: 'Exo 2', sans-serif;
            background: var(--fondo);
            color: var(--corp)
        }

        .navbar-inv {
            background: linear-gradient(135deg, var(--corp), var(--medio));
            border: none;
            border-bottom: 3px solid var(--acento);
            border-radius: 0;
            margin-bottom: 0
        }

        .navbar-inv .navbar-brand {
            color: #fff !important;
            font-weight: 700;
            font-size: 19px
        }

        .navbar-inv .navbar-brand .fa {
            color: var(--acento);
            margin-right: 8px
        }

        .navbar-inv .navbar-nav>li>a {
            color: rgba(255, 255, 255, .8) !important;
            font-size: 13px;
            font-weight: 600;
            padding: 18px 15px;
            transition: .2s
        }

        .navbar-inv .navbar-nav>li>a:hover,
        .navbar-inv .navbar-nav>li.active>a {
            color: var(--acento) !important;
            background: rgba(255, 255, 255, .05) !important
        }

        .navbar-inv .navbar-nav>li.active>a {
            border-bottom: 3px solid var(--acento)
        }

        .sidebar {
            background: #fff;
            border-right: 1px solid var(--borde);
            min-height: calc(100vh - 63px);
            padding: 20px 0;
            box-shadow: 2px 0 8px rgba(26, 43, 74, .06)
        }

        .sidebar-sec {
            padding: 0 20px 10px;
            margin: 10px 0 5px;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 1.5px;
            text-transform: uppercase;
            color: #8a9bbf;
            border-bottom: 1px solid var(--borde)
        }

        .sidebar .nav>li>a {
            color: var(--corp);
            padding: 10px 20px;
            font-size: 13px;
            font-weight: 600;
            border-left: 3px solid transparent;
            transition: .15s
        }

        .sidebar .nav>li>a:hover {
            background: #f0f3f8;
            border-left-color: var(--claro);
            color: var(--claro)
        }

        .sidebar .nav>li.active>a {
            background: #eef2fa;
            border-left-color: var(--acento)
        }

        .sidebar .nav>li>a .fa {
            width: 20px;
            margin-right: 8px;
            text-align: center
        }

        .main {
            padding: 25px
        }

        .bc {
            background: transparent;
            padding: 0;
            margin-bottom: 18px;
            font-size: 12px
        }

        .scard {
            background: #fff;
            border: 1px solid var(--borde);
            border-radius: 6px;
            padding: 20px;
            margin-bottom: 20px;
            border-top: 4px solid var(--claro);
            box-shadow: 0 2px 8px rgba(26, 43, 74, .07)
        }

        .scard.ac {
            border-top-color: var(--acento)
        }

        .scard.vd {
            border-top-color: var(--verde)
        }

        .scard.rj {
            border-top-color: var(--rojo)
        }

        .scard .num {
            font-size: 30px;
            font-weight: 700;
            line-height: 1
        }

        .scard .lbl {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 1px;
            color: #8a9bbf;
            margin-top: 5px
        }

        .scard .ico {
            font-size: 34px;
            color: var(--borde);
            float: right;
            margin-top: -4px
        }

        .panel-inv {
            background: #fff;
            border: 1px solid var(--borde);
            border-radius: 6px;
            box-shadow: 0 2px 8px rgba(26, 43, 74, .07);
            overflow: hidden;
            margin-bottom: 25px
        }

        .panel-inv .ph {
            background: var(--corp);
            color: #fff;
            padding: 13px 20px;
            font-weight: 700;
            font-size: 14px
        }

        .panel-inv .ph .fa {
            color: var(--acento);
            margin-right: 8px
        }

        .panel-inv .pf {
            background: #f5f7fc;
            padding: 10px 15px;
            font-size: 11px;
            color: #8a9bbf
        }

        .t-inv {
            margin-bottom: 0
        }

        .t-inv thead th {
            background: #f5f7fc;
            color: var(--corp);
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 1px;
            border-bottom: 2px solid var(--borde);
            padding: 11px 14px;
            white-space: nowrap
        }

        .t-inv tbody td {
            padding: 11px 14px;
            vertical-align: middle;
            border-color: #edf1f7;
            font-size: 13px
        }

        .t-inv tbody tr:hover {
            background: #f7f9fd
        }

        .bs {
            font-family: 'Source Code Pro', monospace;
            font-size: 12px;
            font-weight: 700;
            padding: 3px 9px;
            border-radius: 4px;
            display: inline-block
        }

        .bs.ok {
            background: #e8f5e9;
            color: #27ae60
        }

        .bs.low {
            background: #fff3e0;
            color: #f39c12
        }

        .bs.out {
            background: #ffebee;
            color: #e74c3c
        }

        .rol-admin {
            background: #1a2b4a;
            color: #fff
        }

        .rol-supervisor {
            background: #2c5282;
            color: #fff
        }

        .rol-operador {
            background: #8a9bbf;
            color: #fff
        }

        .btn-corp {
            background: var(--corp);
            color: #fff;
            border: none;
            font-weight: 600;
            font-size: 13px
        }

        .btn-corp:hover {
            background: var(--medio);
            color: #fff
        }

        .btn-ac {
            background: var(--acento);
            color: var(--corp);
            border: none;
            font-weight: 700
        }

        .btn-ac:hover {
            background: #f0bc2e;
            color: var(--corp)
        }

        .bac {
            padding: 4px 9px;
            font-size: 12px;
            margin: 1px
        }

        /* ── Botones de exportación ── */
        .btn-csv {
            background: #27ae60;
            color: #fff;
            border: none;
            font-weight: 600
        }

        .btn-csv:hover {
            background: #219a52;
            color: #fff
        }

        .btn-xls {
            background: #1D6F42;
            color: #fff;
            border: none;
            font-weight: 600
        }

        .btn-xls:hover {
            background: #155231;
            color: #fff
        }

        .btn-pdf {
            background: #c0392b;
            color: #fff;
            border: none;
            font-weight: 600
        }

        .btn-pdf:hover {
            background: #a93226;
            color: #fff
        }

        .btn-imp {
            background: var(--claro);
            color: #fff;
            border: none;
            font-weight: 600
        }

        .btn-imp:hover {
            background: var(--medio);
            color: #fff
        }

        .fcard {
            background: #fff;
            border: 1px solid var(--borde);
            border-radius: 6px;
            box-shadow: 0 2px 8px rgba(26, 43, 74, .07);
            margin-bottom: 25px
        }

        .fcard .fh {
            background: var(--corp);
            color: #fff;
            padding: 15px 24px;
            border-radius: 6px 6px 0 0;
            font-weight: 700;
            font-size: 15px
        }

        .fcard .fh .fa {
            color: var(--acento);
            margin-right: 9px
        }

        .fcard .fb {
            padding: 24px
        }

        .fsec {
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 1.5px;
            color: #8a9bbf;
            border-bottom: 1px solid var(--borde);
            padding-bottom: 7px;
            margin-bottom: 14px
        }

        .form-control {
            border-color: var(--borde);
            border-radius: 4px;
            font-size: 13px;
            height: 36px
        }

        .form-control:focus {
            border-color: var(--claro);
            box-shadow: 0 0 0 3px rgba(44, 82, 130, .12)
        }

        textarea.form-control {
            height: auto
        }

        .control-label {
            font-weight: 600;
            font-size: 11px;
            color: #5a6a8a;
            text-transform: uppercase;
            letter-spacing: .5px
        }

        .filtros {
            background: #fff;
            border: 1px solid var(--borde);
            border-radius: 6px;
            padding: 14px 18px;
            margin-bottom: 20px;
            box-shadow: 0 1px 4px rgba(26, 43, 74, .05)
        }

        .rep-area {
            background: #fff;
            border: 1px solid var(--borde);
            border-radius: 6px;
            margin-bottom: 20px;
            overflow: hidden
        }

        .rep-area .ra-head {
            background: var(--medio);
            color: #fff;
            padding: 12px 18px;
            font-weight: 700;
            font-size: 13px
        }

        .rep-kpi {
            text-align: center;
            padding: 14px 10px;
            border-right: 1px solid var(--borde)
        }

        .rep-kpi:last-child {
            border-right: none
        }

        .rep-kpi .rk-n {
            font-size: 26px;
            font-weight: 700;
            color: var(--corp)
        }

        .rep-kpi .rk-l {
            font-size: 10px;
            text-transform: uppercase;
            letter-spacing: 1px;
            color: #8a9bbf
        }

        .tag-area {
            display: inline-block;
            background: #eef2fa;
            color: var(--claro);
            border-radius: 3px;
            padding: 2px 8px;
            font-size: 11px;
            font-weight: 700
        }

        .cod {
            font-family: 'Source Code Pro', monospace;
            font-size: 11px;
            background: #eef2fa;
            color: var(--claro);
            padding: 2px 7px;
            border-radius: 3px
        }

        #modalElim .modal-header,
        #modalElimU .modal-header {
            background: var(--rojo);
            color: #fff
        }

        #modalImportar .modal-header {
            background: var(--claro);
            color: #fff
        }

        /* ── Zona de arrastre importación ── */
        .drop-zone {
            border: 2px dashed var(--borde);
            border-radius: 8px;
            padding: 30px;
            text-align: center;
            cursor: pointer;
            transition: all .2s;
            color: #8a9bbf
        }

        .drop-zone:hover,
        .drop-zone.dragover {
            border-color: var(--claro);
            background: #f0f5ff;
            color: var(--claro)
        }

        .drop-zone .fa {
            font-size: 36px;
            margin-bottom: 8px;
            display: block
        }

        /* ── Progreso importación ── */
        #imp-progress {
            display: none
        }

        .footer-inv {
            background: var(--corp);
            color: rgba(255, 255, 255, .45);
            text-align: center;
            padding: 11px;
            font-size: 11px;
            margin-top: 30px
        }

        /* ── Estilos para impresión PDF ── */
        @media print {

            .sidebar,
            .navbar-inv,
            .filtros,
            .ph .pull-right,
            .bac,
            .footer-inv,
            #modalElim,
            #modalElimU,
            #modalImportar,
            .alert {
                display: none !important
            }

            .main {
                padding: 0 !important
            }

            .panel-inv {
                box-shadow: none !important;
                border: 1px solid #ccc !important
            }

            body {
                background: #fff !important
            }
        }

        @media(max-width:768px) {
            .sidebar {
                display: none
            }

            .main {
                padding: 12px
            }
        }
    </style>
</head>

<body>

    <nav class="navbar navbar-inv">
        <div class="container-fluid">
            <div class="navbar-header">
                <button class="navbar-toggle collapsed" data-toggle="collapse" data-target="#nb">
                    <span class="icon-bar"></span><span class="icon-bar"></span><span class="icon-bar"></span>
                </button>
                <a class="navbar-brand" href="?modulo=inventario">
                    <i class="fa fa-cubes"></i> InvControl
                </a>
            </div>
            <div class="collapse navbar-collapse" id="nb">
                <ul class="nav navbar-nav navbar-right">
                    <li><a href="#"><i class="fa fa-user-circle-o"></i> Administrador</a></li>
                    <li><a href="#"><i class="fa fa-sign-out"></i> Salir</a></li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container-fluid" style="padding:0">
        <div class="row" style="margin:0">

            <!-- ════════ SIDEBAR ════════ -->
            <div class="col-sm-2" style="padding:0">
                <div class="sidebar">
                    <div class="sidebar-sec">Inventario</div>
                    <ul class="nav nav-stacked">
                        <li class="<?= $modulo === 'inventario' && $accion === 'listar' ? 'active' : '' ?>">
                            <a href="?modulo=inventario&accion=listar"><i class="fa fa-th-list"></i> Control de
                                Inventario</a>
                        </li>
                        <li class="<?= $modulo === 'inventario' && $accion === 'crear' ? 'active' : '' ?>">
                            <a href="?modulo=inventario&accion=crear"><i class="fa fa-plus-circle"></i> Nuevo
                                Producto</a>
                        </li>
                    </ul>
                    <div class="sidebar-sec" style="margin-top:15px">Usuarios &amp; Reportes</div>
                    <ul class="nav nav-stacked">
                        <li class="<?= $modulo === 'usuarios' && $accion === 'listar' ? 'active' : '' ?>">
                            <a href="?modulo=usuarios&accion=listar"><i class="fa fa-users"></i> Gestión de Usuarios</a>
                        </li>
                        <li class="<?= $modulo === 'usuarios' && $accion === 'crear' ? 'active' : '' ?>">
                            <a href="?modulo=usuarios&accion=crear"><i class="fa fa-user-plus"></i> Nuevo Usuario</a>
                        </li>
                        <li class="<?= $modulo === 'usuarios' && $accion === 'reporte' ? 'active' : '' ?>">
                            <a href="?modulo=usuarios&accion=reporte"><i class="fa fa-bar-chart"></i> Reportes por
                                Área</a>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- ════════ CONTENIDO ════════ -->
            <div class="col-sm-10" style="padding:0">
                <div class="main">

                    <?php if (!empty($mensaje['tipo'])): ?>
                        <div class="alert alert-<?= htmlspecialchars($mensaje['tipo']) ?> alert-dismissible">
                            <button type="button" class="close" data-dismiss="alert">&times;</button>
                            <?= htmlspecialchars($mensaje['texto']) ?>
                        </div>
                    <?php endif; ?>

                    <!-- ══════════════════════════════════════════════
     MÓDULO 1 — INVENTARIO / LISTAR
══════════════════════════════════════════════ -->
                    <?php if ($modulo === 'inventario' && $accion === 'listar'): ?>

                        <ol class="breadcrumb bc">
                            <li><i class="fa fa-home"></i> Inicio</li>
                            <li class="active">Control de Inventario</li>
                        </ol>

                        <!-- KPIs -->
                        <div class="row">
                            <div class="col-sm-4">
                                <div class="scard"><i class="fa fa-cubes ico"></i>
                                    <div class="num"><?= number_format((int) $stats['total']) ?></div>
                                    <div class="lbl">Productos activos</div>
                                </div>
                            </div>
                            <div class="col-sm-4">
                                <div class="scard ac"><i class="fa fa-archive ico"></i>
                                    <div class="num"><?= number_format((int) $stats['stock_total']) ?></div>
                                    <div class="lbl">Unidades en stock</div>
                                </div>
                            </div>
                            <div class="col-sm-4">
                                <div class="scard rj"><i class="fa fa-exclamation-triangle ico"></i>
                                    <div class="num"><?= (int) $stats['bajo_stock'] ?></div>
                                    <div class="lbl">Alertas de stock bajo</div>
                                </div>
                            </div>
                        </div>

                        <!-- Filtros -->
                        <div class="filtros" id="bloque-filtros">
                            <form method="GET" action="" id="form-filtros">
                                <input type="hidden" name="modulo" value="inventario">
                                <input type="hidden" name="accion" value="listar">
                                <div class="row">
                                    <div class="col-sm-4">
                                        <div class="input-group">
                                            <input type="text" name="buscar" class="form-control"
                                                placeholder="Nombre o código..."
                                                value="<?= htmlspecialchars($_GET['buscar'] ?? '') ?>">
                                            <span class="input-group-btn"><button class="btn btn-corp"><i
                                                        class="fa fa-search"></i></button></span>
                                        </div>
                                    </div>
                                    <div class="col-sm-3">
                                        <select name="categoria_id" class="form-control">
                                            <option value="">— Todas las categorías —</option>
                                            <?php foreach ($categorias as $c): ?>
                                                <option value="<?= (int) $c['id'] ?>"
                                                    <?= ((int) ($_GET['categoria_id'] ?? 0) === (int) $c['id']) ? 'selected' : '' ?>>
                                                    <?= htmlspecialchars($c['nombre']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-sm-3">
                                        <select name="area_id" class="form-control">
                                            <option value="">— Todas las áreas —</option>
                                            <?php foreach ($areas as $a): ?>
                                                <option value="<?= (int) $a['id'] ?>"
                                                    <?= ((int) ($_GET['area_id'] ?? 0) === (int) $a['id']) ? 'selected' : '' ?>>
                                                    <?= htmlspecialchars($a['nombre']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-sm-2">
                                        <div class="checkbox" style="margin:7px 0">
                                            <label><input type="checkbox" name="stock_bajo"
                                                    <?= isset($_GET['stock_bajo']) ? 'checked' : '' ?>> Solo alertas</label>
                                        </div>
                                    </div>
                                </div>
                                <div class="row" style="margin-top:8px">
                                    <div class="col-sm-12 text-right">
                                        <button type="submit" class="btn btn-corp btn-sm"><i class="fa fa-filter"></i>
                                            Filtrar</button>
                                        <a href="?modulo=inventario&accion=listar" class="btn btn-default btn-sm"><i
                                                class="fa fa-times"></i> Limpiar</a>
                                    </div>
                                </div>
                            </form>
                        </div>

                        <!-- ┌──────────────────────────────────────────────────────────┐
     │ PANEL TABLA con barra de acciones (export + import)     │
     └──────────────────────────────────────────────────────────┘ -->
                        <div class="panel-inv" id="tabla-productos">
                            <div class="ph clearfix">
                                <i class="fa fa-list-ul"></i> Lista de Productos
                                <div class="pull-right" style="display:flex;gap:5px;flex-wrap:wrap;align-items:center">

                                    <!-- Exportar -->
                                    <div class="btn-group" title="Exportar con los filtros activos">
                                        <button type="button" class="btn btn-default btn-sm dropdown-toggle"
                                            data-toggle="dropdown" style="font-size:12px;font-weight:600">
                                            <i class="fa fa-download"></i> Exportar <span class="caret"></span>
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-right">
                                            <li><a href="#" id="btn-exp-pdf">
                                                    <i class="fa fa-file-pdf-o" style="color:#c0392b"></i> &nbsp;Exportar
                                                    PDF</a>
                                            </li>
                                            <li><a href="?modulo=inventario&accion=exportar&formato=excel&<?= htmlspecialchars($qs_filtros) ?>"
                                                    id="btn-exp-xls">
                                                    <i class="fa fa-file-excel-o" style="color:#1D6F42"></i> &nbsp;Exportar
                                                    Excel (.xls)</a>
                                            </li>
                                            <li><a href="?modulo=inventario&accion=exportar&formato=csv&<?= htmlspecialchars($qs_filtros) ?>"
                                                    id="btn-exp-csv">
                                                    <i class="fa fa-file-text-o" style="color:#27ae60"></i> &nbsp;Exportar
                                                    CSV</a>
                                            </li>
                                            <li class="divider"></li>
                                            <li><a href="#" id="btn-plantilla-csv">
                                                    <i class="fa fa-file-code-o" style="color:#8a9bbf"></i> &nbsp;Descargar
                                                    plantilla CSV</a>
                                            </li>
                                        </ul>
                                    </div>

                                    <!-- Importar -->
                                    <button type="button" class="btn btn-imp btn-sm" data-toggle="modal"
                                        data-target="#modalImportar" style="font-size:12px">
                                        <i class="fa fa-upload"></i> Importar
                                    </button>

                                    <!-- Nuevo producto -->
                                    <a href="?modulo=inventario&accion=crear" class="btn btn-ac btn-sm"
                                        style="font-size:12px">
                                        <i class="fa fa-plus"></i> Nuevo Producto
                                    </a>
                                </div>
                            </div>

                            <!-- Tabla -->
                            <div class="table-responsive">
                                <table class="table t-inv table-hover" id="tbl-inv">
                                    <thead>
                                        <tr>
                                            <th>#</th>
                                            <th>Código</th>
                                            <th>Producto</th>
                                            <th>Categoría</th>
                                            <th>Área</th>
                                            <th>Stock</th>
                                            <th>Ubicación</th>
                                            <th class="no-print">Acciones</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($productos)): ?>
                                            <tr>
                                                <td colspan="8" class="text-center" style="padding:40px;color:#bbb">
                                                    <i class="fa fa-inbox fa-3x"
                                                        style="display:block;margin-bottom:10px;opacity:.3"></i>
                                                    No se encontraron productos.
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($productos as $i => $pr): ?>
                                                <?php $sc = $pr['stock'] == 0 ? 'out' : ($pr['stock'] <= $pr['stock_minimo'] ? 'low' : 'ok'); ?>
                                                <tr>
                                                    <td style="color:#bbb;font-size:11px"><?= $i + 1 ?></td>
                                                    <td><span class="cod"><?= htmlspecialchars($pr['codigo']) ?></span></td>
                                                    <td>
                                                        <strong><?= htmlspecialchars($pr['nombre']) ?></strong>
                                                        <?php if ($pr['descripcion']): ?>
                                                            <br><small
                                                                class="text-muted"><?= htmlspecialchars(mb_substr($pr['descripcion'], 0, 55)) ?>…</small>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td><?= htmlspecialchars($pr['categoria'] ?? '—') ?></td>
                                                    <td><span
                                                            class="tag-area"><?= htmlspecialchars($pr['area_nombre'] ?? '—') ?></span>
                                                    </td>
                                                    <td><span class="bs <?= $sc ?>"><?= (int) $pr['stock'] ?> /
                                                            <?= (int) $pr['stock_minimo'] ?></span></td>
                                                    <td><small><?= htmlspecialchars($pr['ubicacion'] ?? '—') ?></small></td>
                                                    <td class="no-print">
                                                        <a href="?modulo=inventario&accion=editar&id=<?= (int) $pr['id'] ?>"
                                                            class="btn btn-warning bac" title="Editar"><i
                                                                class="fa fa-pencil"></i></a>
                                                        <button class="btn btn-danger bac btn-elim" data-id="<?= (int) $pr['id'] ?>"
                                                            data-nombre="<?= htmlspecialchars($pr['nombre']) ?>" title="Eliminar"><i
                                                                class="fa fa-trash"></i></button>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>

                            <div class="pf">
                                <i class="fa fa-info-circle"></i> <?= count($productos) ?> producto(s) mostrado(s). &nbsp;
                                <span style="color:var(--verde)">■</span> OK &nbsp;
                                <span style="color:var(--naranja)">■</span> Bajo mínimo &nbsp;
                                <span style="color:var(--rojo)">■</span> Sin stock &nbsp;&nbsp;
                                <span class="pull-right" style="font-size:10px;opacity:.6">
                                    Exportar respeta los filtros activos
                                </span>
                            </div>
                        </div>

                    <?php endif; /* fin inventario/listar */ ?>


                    <!-- ══════════════════════════════════════════════
     MÓDULO 1B — NUEVO / EDITAR PRODUCTO
══════════════════════════════════════════════ -->
                    <?php if ($modulo === 'inventario' && ($accion === 'crear' || $accion === 'editar')): ?>

                        <ol class="breadcrumb bc">
                            <li><a href="?modulo=inventario&accion=listar">Inventario</a></li>
                            <li class="active"><?= $accion === 'crear' ? 'Nuevo Producto' : 'Editar Producto' ?></li>
                        </ol>

                        <div class="fcard">
                            <div class="fh">
                                <i class="fa <?= $accion === 'crear' ? 'fa-plus-circle' : 'fa-pencil-square' ?>"></i>
                                <?= $accion === 'crear' ? 'Registrar Nuevo Producto' : 'Editar: ' . htmlspecialchars($producto['nombre']) ?>
                            </div>
                            <div class="fb">
                                <form method="POST" action="" id="fp">
                                    <input type="hidden" name="_accion"
                                        value="<?= $accion === 'crear' ? 'prod_crear' : 'prod_actualizar' ?>">
                                    <?php if ($accion === 'editar'): ?><input type="hidden" name="id"
                                            value="<?= (int) $producto['id'] ?>"><?php endif; ?>

                                    <div class="fsec"><i class="fa fa-tag"></i> Identificación</div>
                                    <div class="row">
                                        <div class="col-sm-4">
                                            <div class="form-group">
                                                <label class="control-label">Código <span
                                                        class="text-danger">*</span></label>
                                                <input type="text" name="codigo" class="form-control" required
                                                    placeholder="Ej: PROD-001"
                                                    value="<?= htmlspecialchars($producto['codigo'] ?? '') ?>">
                                            </div>
                                        </div>
                                        <div class="col-sm-8">
                                            <div class="form-group">
                                                <label class="control-label">Nombre del Producto <span
                                                        class="text-danger">*</span></label>
                                                <input type="text" name="nombre" class="form-control" required
                                                    placeholder="Nombre completo"
                                                    value="<?= htmlspecialchars($producto['nombre'] ?? '') ?>">
                                            </div>
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label class="control-label">Descripción</label>
                                        <textarea name="descripcion" class="form-control"
                                            rows="2"><?= htmlspecialchars($producto['descripcion'] ?? '') ?></textarea>
                                    </div>

                                    <div class="fsec" style="margin-top:18px"><i class="fa fa-sitemap"></i> Clasificación y
                                        Área</div>
                                    <div class="row">
                                        <div class="col-sm-4">
                                            <div class="form-group">
                                                <label class="control-label">Categoría</label>
                                                <select name="categoria_id" class="form-control">
                                                    <option value="">— Sin categoría —</option>
                                                    <?php foreach ($categorias as $c): ?>
                                                        <option value="<?= (int) $c['id'] ?>"
                                                            <?= ((int) ($producto['categoria_id'] ?? 0) === (int) $c['id']) ? 'selected' : '' ?>>
                                                            <?= htmlspecialchars($c['nombre']) ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                        </div>
                                        <div class="col-sm-4">
                                            <div class="form-group">
                                                <label class="control-label">Área responsable</label>
                                                <select name="area_id" class="form-control">
                                                    <option value="">— Sin área —</option>
                                                    <?php foreach ($areas as $a): ?>
                                                        <option value="<?= (int) $a['id'] ?>"
                                                            <?= ((int) ($producto['area_id'] ?? 0) === (int) $a['id']) ? 'selected' : '' ?>>
                                                            <?= htmlspecialchars($a['nombre']) ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                        </div>
                                        <div class="col-sm-4">
                                            <div class="form-group">
                                                <label class="control-label">Ubicación en almacén</label>
                                                <input type="text" name="ubicacion" class="form-control"
                                                    placeholder="Ej: Estante B-2"
                                                    value="<?= htmlspecialchars($producto['ubicacion'] ?? '') ?>">
                                            </div>
                                        </div>
                                    </div>

                                    <div class="fsec" style="margin-top:18px"><i class="fa fa-archive"></i> Stock</div>
                                    <div class="row">
                                        <div class="col-sm-3">
                                            <div class="form-group">
                                                <label class="control-label">Stock actual <span
                                                        class="text-danger">*</span></label>
                                                <input type="number" name="stock" class="form-control" required min="0"
                                                    placeholder="0"
                                                    value="<?= htmlspecialchars($producto['stock'] ?? '0') ?>">
                                            </div>
                                        </div>
                                        <div class="col-sm-3">
                                            <div class="form-group">
                                                <label class="control-label">Stock mínimo <span
                                                        class="text-danger">*</span></label>
                                                <input type="number" name="stock_minimo" class="form-control" required
                                                    min="0" placeholder="5"
                                                    value="<?= htmlspecialchars($producto['stock_minimo'] ?? '5') ?>">
                                                <span class="help-block" style="font-size:11px">Alerta al alcanzar este
                                                    valor</span>
                                            </div>
                                        </div>
                                    </div>
                                    <hr>
                                    <button type="submit" class="btn btn-ac btn-lg">
                                        <i class="fa fa-save"></i>
                                        <?= $accion === 'crear' ? 'Registrar Producto' : 'Guardar Cambios' ?>
                                    </button>
                                    &nbsp;
                                    <a href="?modulo=inventario&accion=listar" class="btn btn-default btn-lg">
                                        <i class="fa fa-times"></i> Cancelar
                                    </a>
                                </form>
                            </div>
                        </div>

                    <?php endif; /* fin inventario crear/editar */ ?>


                    <!-- ══════════════════════════════════════════════
     MÓDULO 2 — USUARIOS: LISTAR
══════════════════════════════════════════════ -->
                    <?php if ($modulo === 'usuarios' && $accion === 'listar'): ?>

                        <ol class="breadcrumb bc">
                            <li><i class="fa fa-home"></i> Inicio</li>
                            <li class="active">Gestión de Usuarios</li>
                        </ol>

                        <div class="panel-inv">
                            <div class="ph clearfix">
                                <i class="fa fa-users"></i> Usuarios del Sistema
                                <div class="pull-right">
                                    <a href="?modulo=usuarios&accion=reporte" class="btn btn-default btn-sm"
                                        style="margin-right:5px">
                                        <i class="fa fa-bar-chart"></i> Ver Reportes
                                    </a>
                                    <a href="?modulo=usuarios&accion=crear" class="btn btn-ac btn-sm">
                                        <i class="fa fa-user-plus"></i> Nuevo Usuario
                                    </a>
                                </div>
                            </div>
                            <div class="table-responsive">
                                <table class="table t-inv table-hover">
                                    <thead>
                                        <tr>
                                            <th>#</th>
                                            <th>Nombre</th>
                                            <th>Email</th>
                                            <th>Rol</th>
                                            <th>Área</th>
                                            <th>Acciones</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($usuarios)): ?>
                                            <tr>
                                                <td colspan="6" class="text-center" style="padding:40px;color:#bbb">
                                                    <i class="fa fa-users fa-3x"
                                                        style="display:block;margin-bottom:10px;opacity:.3"></i>
                                                    No hay usuarios registrados.
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($usuarios as $i => $u): ?>
                                                <tr>
                                                    <td style="color:#bbb;font-size:11px"><?= $i + 1 ?></td>
                                                    <td><strong><?= htmlspecialchars($u['nombre']) ?></strong></td>
                                                    <td><small><?= htmlspecialchars($u['email']) ?></small></td>
                                                    <td><span
                                                            class="label label-default rol-<?= $u['rol'] ?>"><?= htmlspecialchars($u['rol']) ?></span>
                                                    </td>
                                                    <td><span
                                                            class="tag-area"><?= htmlspecialchars($u['area_nombre'] ?? '—') ?></span>
                                                    </td>
                                                    <td>
                                                        <a href="?modulo=usuarios&accion=reporte&area_id=<?= (int) $u['area_id'] ?>"
                                                            class="btn btn-info bac" title="Reporte del área"><i
                                                                class="fa fa-bar-chart"></i></a>
                                                        <a href="?modulo=usuarios&accion=editar&id=<?= (int) $u['id'] ?>"
                                                            class="btn btn-warning bac" title="Editar"><i
                                                                class="fa fa-pencil"></i></a>
                                                        <button class="btn btn-danger bac btn-elim-u" data-id="<?= (int) $u['id'] ?>"
                                                            data-nombre="<?= htmlspecialchars($u['nombre']) ?>" title="Eliminar"><i
                                                                class="fa fa-trash"></i></button>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    <?php endif; ?>


                    <!-- ══════════════════════════════════════════════
     MÓDULO 2B — USUARIO: CREAR / EDITAR
══════════════════════════════════════════════ -->
                    <?php if ($modulo === 'usuarios' && ($accion === 'crear' || $accion === 'editar')): ?>

                        <ol class="breadcrumb bc">
                            <li><a href="?modulo=usuarios&accion=listar">Usuarios</a></li>
                            <li class="active"><?= $accion === 'crear' ? 'Nuevo Usuario' : 'Editar Usuario' ?></li>
                        </ol>
                        <div class="fcard">
                            <div class="fh">
                                <i class="fa <?= $accion === 'crear' ? 'fa-user-plus' : 'fa-pencil-square' ?>"></i>
                                <?= $accion === 'crear' ? 'Registrar Nuevo Usuario' : 'Editar: ' . htmlspecialchars($usuario['nombre']) ?>
                            </div>
                            <div class="fb">
                                <form method="POST" action="">
                                    <input type="hidden" name="_accion"
                                        value="<?= $accion === 'crear' ? 'usr_crear' : 'usr_actualizar' ?>">
                                    <?php if ($accion === 'editar'): ?><input type="hidden" name="id"
                                            value="<?= (int) $usuario['id'] ?>"><?php endif; ?>
                                    <div class="row">
                                        <div class="col-sm-6">
                                            <div class="form-group">
                                                <label class="control-label">Nombre completo <span
                                                        class="text-danger">*</span></label>
                                                <input type="text" name="nombre" class="form-control" required
                                                    value="<?= htmlspecialchars($usuario['nombre'] ?? '') ?>">
                                            </div>
                                        </div>
                                        <div class="col-sm-6">
                                            <div class="form-group">
                                                <label class="control-label">Email <span
                                                        class="text-danger">*</span></label>
                                                <input type="email" name="email" class="form-control" required
                                                    value="<?= htmlspecialchars($usuario['email'] ?? '') ?>">
                                            </div>
                                        </div>
                                    </div>
                                    <div class="row">
                                        <div class="col-sm-4">
                                            <div class="form-group">
                                                <label class="control-label">Rol</label>
                                                <select name="rol" class="form-control">
                                                    <?php foreach (['admin', 'supervisor', 'operador'] as $r): ?>
                                                        <option value="<?= $r ?>"
                                                            <?= (($usuario['rol'] ?? 'operador') === $r) ? 'selected' : '' ?>><?= $r ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                        </div>
                                        <div class="col-sm-4">
                                            <div class="form-group">
                                                <label class="control-label">Área / Equipo</label>
                                                <select name="area_id" class="form-control">
                                                    <option value="">— Sin área —</option>
                                                    <?php foreach ($areas as $a): ?>
                                                        <option value="<?= (int) $a['id'] ?>"
                                                            <?= ((int) ($usuario['area_id'] ?? 0) === (int) $a['id']) ? 'selected' : '' ?>>
                                                            <?= htmlspecialchars($a['nombre']) ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                        </div>
                                    </div>
                                    <hr>
                                    <button type="submit" class="btn btn-ac btn-lg">
                                        <i class="fa fa-save"></i>
                                        <?= $accion === 'crear' ? 'Crear Usuario' : 'Guardar Cambios' ?>
                                    </button>
                                    &nbsp;
                                    <a href="?modulo=usuarios&accion=listar" class="btn btn-default btn-lg"><i
                                            class="fa fa-times"></i> Cancelar</a>
                                </form>
                            </div>
                        </div>
                    <?php endif; ?>


                    <!-- ══════════════════════════════════════════════
     MÓDULO 2C — REPORTES POR ÁREA
══════════════════════════════════════════════ -->
                    <?php if ($modulo === 'usuarios' && $accion === 'reporte'): ?>

                        <ol class="breadcrumb bc">
                            <li><a href="?modulo=usuarios&accion=listar">Usuarios</a></li>
                            <li class="active">Reportes por Área</li>
                        </ol>

                        <div class="filtros">
                            <form method="GET" action="" class="form-inline">
                                <input type="hidden" name="modulo" value="usuarios">
                                <input type="hidden" name="accion" value="reporte">
                                <label style="font-weight:600;margin-right:10px;font-size:13px"><i class="fa fa-filter"></i>
                                    Filtrar por área:</label>
                                <select name="area_id" class="form-control" style="width:220px;margin-right:10px">
                                    <option value="">— Resumen general —</option>
                                    <?php foreach ($areas as $a): ?>
                                        <option value="<?= (int) $a['id'] ?>"
                                            <?= ((int) ($_GET['area_id'] ?? 0) === (int) $a['id']) ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($a['nombre']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" class="btn btn-corp"><i class="fa fa-search"></i> Ver Reporte</button>
                            </form>
                        </div>

                        <?php
                        $areaId = (int) ($_GET['area_id'] ?? 0);
                        if ($areaId && !empty($reporte['productos'])):
                            $res = $reporte['resumen'];
                            $equipo = $reporte['equipo'];
                            $prods = $reporte['productos'];
                            $areaNom = '';
                            foreach ($areas as $a) {
                                if ((int) $a['id'] === $areaId) {
                                    $areaNom = $a['nombre'];
                                    break;
                                }
                            }
                            ?>
                            <div class="rep-area">
                                <div class="ra-head"><i class="fa fa-map-marker"></i> <?= htmlspecialchars($areaNom) ?></div>
                                <div class="row" style="margin:0;border-bottom:1px solid var(--borde)">
                                    <div class="col-sm-4 rep-kpi">
                                        <div class="rk-n"><?= (int) $res['total'] ?></div>
                                        <div class="rk-l">Productos del área</div>
                                    </div>
                                    <div class="col-sm-4 rep-kpi">
                                        <div class="rk-n"><?= (int) $res['unidades'] ?></div>
                                        <div class="rk-l">Unidades en stock</div>
                                    </div>
                                    <div class="col-sm-4 rep-kpi">
                                        <div class="rk-n"
                                            style="color:<?= (int) $res['alertas'] > 0 ? 'var(--rojo)' : 'var(--verde)' ?>">
                                            <?= (int) $res['alertas'] ?></div>
                                        <div class="rk-l">Alertas de stock</div>
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-sm-8">
                                    <div class="panel-inv">
                                        <div class="ph"><i class="fa fa-cubes"></i> Inventario del área</div>
                                        <div class="table-responsive">
                                            <table class="table t-inv">
                                                <thead>
                                                    <tr>
                                                        <th>Código</th>
                                                        <th>Producto</th>
                                                        <th>Categoría</th>
                                                        <th>Stock</th>
                                                        <th>Mín.</th>
                                                        <th>Estado</th>
                                                        <th>Ubicación</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach ($prods as $pr):
                                                        $sc = $pr['stock'] == 0 ? 'out' : ($pr['stock'] <= $pr['stock_minimo'] ? 'low' : 'ok');
                                                        $el = ['ok' => 'OK', 'low' => 'Stock bajo', 'out' => 'Sin stock']; ?>
                                                        <tr>
                                                            <td><span class="cod"><?= htmlspecialchars($pr['codigo']) ?></span></td>
                                                            <td><?= htmlspecialchars($pr['nombre']) ?></td>
                                                            <td><?= htmlspecialchars($pr['categoria'] ?? '—') ?></td>
                                                            <td><?= (int) $pr['stock'] ?></td>
                                                            <td><?= (int) $pr['stock_minimo'] ?></td>
                                                            <td><span class="bs <?= $sc ?>"><?= $el[$sc] ?></span></td>
                                                            <td><small><?= htmlspecialchars($pr['ubicacion'] ?? '—') ?></small></td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-sm-4">
                                    <div class="panel-inv">
                                        <div class="ph"><i class="fa fa-users"></i> Equipo del área</div>
                                        <ul class="list-group" style="margin-bottom:0;border-radius:0">
                                            <?php if (empty($equipo)): ?>
                                                <li class="list-group-item text-muted" style="font-size:13px">Sin usuarios asignados
                                                </li>
                                            <?php else:
                                                foreach ($equipo as $u): ?>
                                                    <li class="list-group-item" style="padding:10px 15px">
                                                        <strong
                                                            style="font-size:13px"><?= htmlspecialchars($u['nombre']) ?></strong><br>
                                                        <small class="text-muted"><?= htmlspecialchars($u['email']) ?></small><br>
                                                        <span class="label label-default rol-<?= $u['rol'] ?>"
                                                            style="font-size:10px"><?= $u['rol'] ?></span>
                                                    </li>
                                                <?php endforeach; endif; ?>
                                        </ul>
                                    </div>
                                </div>
                            </div>

                        <?php elseif (!$areaId && !empty($reporte['general'])): ?>
                            <div class="panel-inv">
                                <div class="ph"><i class="fa fa-globe"></i> Resumen General por Área</div>
                                <div class="table-responsive">
                                    <table class="table t-inv">
                                        <thead>
                                            <tr>
                                                <th>Área</th>
                                                <th>Productos</th>
                                                <th>Unidades en stock</th>
                                                <th>Alertas</th>
                                                <th>Acciones</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($reporte['general'] as $row): ?>
                                                <tr>
                                                    <td><span class="tag-area"><?= htmlspecialchars($row['nombre']) ?></span></td>
                                                    <td><?= (int) $row['total'] ?></td>
                                                    <td><?= number_format((int) $row['unidades']) ?></td>
                                                    <td><?= (int) $row['alertas'] > 0 ? '<span class="bs out">' . (int) $row['alertas'] . ' alertas</span>' : '<span class="bs ok">Sin alertas</span>' ?>
                                                    </td>
                                                    <td><a href="?modulo=usuarios&accion=reporte&area_id=<?= (int) $row['id'] ?>"
                                                            class="btn btn-corp bac"><i class="fa fa-search"></i> Ver detalle</a>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="alert alert-info"><i class="fa fa-info-circle"></i> Selecciona un área para ver su
                                reporte.</div>
                        <?php endif; ?>

                    <?php endif; /* fin reporte */ ?>

                </div>
            </div>
        </div>
    </div>

    <!-- ════════════════════════════════════════════════
     MODAL IMPORTAR
════════════════════════════════════════════════ -->
    <div class="modal fade" id="modalImportar" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <button class="close" data-dismiss="modal" style="color:#fff">&times;</button>
                    <h4 class="modal-title"><i class="fa fa-upload"></i> Importar Productos</h4>
                </div>
                <div class="modal-body">

                    <!-- Instrucciones -->
                    <div class="alert alert-info" style="font-size:12px">
                        <i class="fa fa-info-circle"></i>
                        <strong>Columnas requeridas en el archivo:</strong>
                        <code>codigo</code>, <code>nombre</code> &nbsp;|&nbsp;
                        <strong>Opcionales:</strong>
                        <code>descripcion</code>, <code>stock</code>, <code>stock_minimo</code>, <code>ubicacion</code>
                        <br>La primera fila debe ser la cabecera.
                        <a href="#" id="dl-plantilla-modal" style="margin-left:6px"><i class="fa fa-download"></i>
                            Descargar plantilla CSV</a>
                    </div>

                    <form method="POST" action="" enctype="multipart/form-data" id="form-importar">
                        <input type="hidden" name="_accion" value="prod_importar">

                        <!-- Drop zone -->
                        <div class="drop-zone" id="drop-zone">
                            <i class="fa fa-cloud-upload"></i>
                            <strong>Arrastra tu archivo aquí</strong><br>
                            <small>o haz clic para seleccionar</small><br>
                            <small class="text-muted" style="font-size:11px">Formatos: CSV (.csv) · Excel (.xlsx,
                                .xls)</small>
                            <input type="file" name="archivo" id="inp-archivo" accept=".csv,.xlsx,.xls"
                                style="position:absolute;width:100%;height:100%;top:0;left:0;opacity:0;cursor:pointer">
                        </div>
                        <div id="archivo-seleccionado" style="display:none;margin-top:8px" class="alert alert-success">
                            <i class="fa fa-file"></i> <span id="nombre-archivo"></span>
                            <button type="button" class="close" id="quitar-archivo"
                                style="font-size:14px">&times;</button>
                        </div>

                        <!-- Modo de importación -->
                        <div style="margin-top:14px">
                            <label class="control-label">Si el código ya existe:</label>
                            <div class="radio"><label>
                                    <input type="radio" name="modo_importar" value="omitir" checked>
                                    <strong>Omitir</strong> — no modifica el producto existente
                                </label></div>
                            <div class="radio"><label>
                                    <input type="radio" name="modo_importar" value="actualizar">
                                    <strong>Actualizar</strong> — sobreescribe los datos del producto existente
                                </label></div>
                        </div>

                        <!-- Barra de progreso -->
                        <div id="imp-progress" style="margin-top:12px">
                            <div class="progress">
                                <div class="progress-bar progress-bar-striped active" style="width:100%">Procesando…
                                </div>
                            </div>
                        </div>
                    </form>

                    <?php if (!$XLSX_IMPORT): ?>
                        <div class="alert alert-warning" style="font-size:12px;margin-top:10px">
                            <i class="fa fa-warning"></i>
                            <strong>Importación Excel no disponible.</strong>
                            Instala <code>phpoffice/phpspreadsheet</code> con Composer para habilitarla.
                            CSV siempre funciona.
                        </div>
                    <?php endif; ?>

                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-default" data-dismiss="modal">Cancelar</button>
                    <button type="submit" form="form-importar" class="btn btn-imp" id="btn-importar-ok" disabled>
                        <i class="fa fa-upload"></i> Iniciar importación
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- ════════ MODAL ELIMINAR PRODUCTO ════════ -->
    <div class="modal fade" id="modalElim" tabindex="-1">
        <div class="modal-dialog modal-sm">
            <div class="modal-content">
                <div class="modal-header">
                    <button class="close" data-dismiss="modal" style="color:#fff">&times;</button>
                    <h4 class="modal-title"><i class="fa fa-exclamation-triangle"></i> Confirmar eliminación</h4>
                </div>
                <div class="modal-body">
                    <p>¿Desactivar el producto <strong id="melim-n"></strong>?</p>
                    <p class="text-muted" style="font-size:12px">El registro se conserva en el historial.</p>
                </div>
                <div class="modal-footer">
                    <form method="POST" action="">
                        <input type="hidden" name="_accion" value="prod_eliminar">
                        <input type="hidden" name="id" id="melim-id">
                        <button type="button" class="btn btn-default" data-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-danger"><i class="fa fa-trash"></i> Eliminar</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- ════════ MODAL ELIMINAR USUARIO ════════ -->
    <div class="modal fade" id="modalElimU" tabindex="-1">
        <div class="modal-dialog modal-sm">
            <div class="modal-content">
                <div class="modal-header">
                    <button class="close" data-dismiss="modal" style="color:#fff">&times;</button>
                    <h4 class="modal-title"><i class="fa fa-exclamation-triangle"></i> Desactivar usuario</h4>
                </div>
                <div class="modal-body">
                    <p>¿Desactivar a <strong id="melimu-n"></strong>?</p>
                </div>
                <div class="modal-footer">
                    <form method="POST" action="">
                        <input type="hidden" name="_accion" value="usr_eliminar">
                        <input type="hidden" name="id" id="melimu-id">
                        <button type="button" class="btn btn-default" data-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-danger"><i class="fa fa-trash"></i> Desactivar</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="footer-inv">
        <i class="fa fa-cubes"></i> InvControl &mdash; <?= date('Y') ?> &nbsp;|&nbsp;
        PHP <?= PHP_VERSION ?> &nbsp;|&nbsp; Bootstrap 3.4 &nbsp;|&nbsp; MySQL PDO &nbsp;|&nbsp;
        Export: CSV · Excel · PDF (jsPDF) &nbsp;|&nbsp; Import: CSV<?= $XLSX_IMPORT ? ' · Excel' : '' ?>
    </div>

    <!-- ════════════════════════════════════════════════
     SCRIPTS
════════════════════════════════════════════════ -->
    <script src="https://ajax.googleapis.com/ajax/libs/jquery/1.12.4/jquery.min.js"></script>
    <script src="https://maxcdn.bootstrapcdn.com/bootstrap/3.4.1/js/bootstrap.min.js"></script>

    <!-- jsPDF para exportar PDF en el cliente -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.31/jspdf.plugin.autotable.min.js"></script>

    <script>
        $(function () {

            // ════════════════════════════════════════
            //  MODALES ELIMINAR
            // ════════════════════════════════════════
            $('.btn-elim').on('click', function () {
                $('#melim-id').val($(this).data('id'));
                $('#melim-n').text($(this).data('nombre'));
                $('#modalElim').modal('show');
            });
            $('.btn-elim-u').on('click', function () {
                $('#melimu-id').val($(this).data('id'));
                $('#melimu-n').text($(this).data('nombre'));
                $('#modalElimU').modal('show');
            });

            // ════════════════════════════════════════
            //  EXPORTAR PDF (jsPDF + autoTable)
            // ════════════════════════════════════════
            $('#btn-exp-pdf').on('click', function (e) {
                e.preventDefault();
                var { jsPDF } = window.jspdf;
                var doc = new jsPDF({ orientation: 'landscape', unit: 'mm', format: 'a4' });

                // Encabezado
                doc.setFillColor(26, 43, 74);
                doc.rect(0, 0, 297, 18, 'F');
                doc.setTextColor(230, 168, 23);
                doc.setFontSize(13); doc.setFont('helvetica', 'bold');
                doc.text('InvControl — Lista de Productos', 10, 12);
                doc.setTextColor(255, 255, 255);
                doc.setFontSize(9); doc.setFont('helvetica', 'normal');
                doc.text('Generado: ' + new Date().toLocaleString('es-PE'), 200, 12);

                // Recopilar filas de la tabla HTML
                var heads = [['#', 'Código', 'Producto', 'Categoría', 'Área', 'Stock', 'Mín.', 'Ubicación', 'Estado']];
                var body = [];
                $('#tbl-inv tbody tr').each(function (i, row) {
                    var cells = $(row).find('td');
                    if (cells.length < 7) return;
                    var stockTxt = cells.eq(5).find('.bs').text().trim();
                    var estado = cells.eq(5).find('.bs').hasClass('out') ? 'Sin stock'
                        : cells.eq(5).find('.bs').hasClass('low') ? 'Stock bajo' : 'OK';
                    body.push([
                        cells.eq(0).text().trim(),
                        cells.eq(1).text().trim(),
                        cells.eq(2).find('strong').text().trim(),
                        cells.eq(3).text().trim(),
                        cells.eq(4).text().trim(),
                        stockTxt.split('/')[0].trim(),
                        stockTxt.split('/')[1] ? stockTxt.split('/')[1].trim() : '',
                        cells.eq(6).text().trim(),
                        estado
                    ]);
                });

                doc.autoTable({
                    head: heads,
                    body: body,
                    startY: 22,
                    theme: 'grid',
                    styles: { fontSize: 8, cellPadding: 2 },
                    headStyles: { fillColor: [26, 43, 74], textColor: [255, 255, 255], fontStyle: 'bold' },
                    alternateRowStyles: { fillColor: [245, 247, 252] },
                    didParseCell: function (data) {
                        if (data.section === 'body') {
                            var est = data.row.raw[8];
                            if (est === 'Sin stock') { data.cell.styles.fillColor = [255, 235, 238]; data.cell.styles.textColor = [231, 76, 60]; }
                            if (est === 'Stock bajo') { data.cell.styles.fillColor = [255, 243, 224]; data.cell.styles.textColor = [243, 156, 18]; }
                        }
                    },
                    foot: [['', '', '', '', '', '', '', '', 'Total: ' + body.length + ' productos']],
                    footStyles: { fillColor: [240, 243, 248], textColor: [26, 43, 74], fontStyle: 'bold' }
                });

                var fecha = new Date().toISOString().slice(0, 10).replace(/-/g, '');
                doc.save('inventario_' + fecha + '.pdf');
            });

            // ════════════════════════════════════════
            //  DESCARGA PLANTILLA CSV
            // ════════════════════════════════════════
            function descargarPlantillaCSV() {
                var csv = '\uFEFF' + 'codigo;nombre;descripcion;stock;stock_minimo;ubicacion\n';
                csv += 'PROD-001;Ejemplo Producto;Descripción opcional;10;3;Estante A-1\n';
                csv += 'PROD-002;Otro Producto;;25;5;Estante B-2\n';
                var blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
                var a = document.createElement('a');
                a.href = URL.createObjectURL(blob);
                a.download = 'plantilla_inventario.csv';
                a.click();
            }
            $('#btn-plantilla-csv, #dl-plantilla-modal').on('click', function (e) { e.preventDefault(); descargarPlantillaCSV(); });

            // ════════════════════════════════════════
            //  MODAL IMPORTAR — Drop zone & preview
            // ════════════════════════════════════════
            var $dz = $('#drop-zone');
            var $inp = $('#inp-archivo');
            var $sel = $('#archivo-seleccionado');
            var $nomA = $('#nombre-archivo');
            var $btnOk = $('#btn-importar-ok');

            function mostrarArchivo(name) {
                $nomA.text(name);
                $sel.show();
                $dz.hide();
                $btnOk.prop('disabled', false);
            }

            $inp.on('change', function () { if (this.files[0]) mostrarArchivo(this.files[0].name); });

            $dz.on('dragover', function (e) {
                e.preventDefault(); $(this).addClass('dragover');
            }).on('dragleave drop', function (e) {
                e.preventDefault(); $(this).removeClass('dragover');
                if (e.type === 'drop' && e.originalEvent.dataTransfer.files[0]) {
                    var file = e.originalEvent.dataTransfer.files[0];
                    // Asignar al input real
                    var dt = new DataTransfer(); dt.items.add(file);
                    $inp[0].files = dt.files;
                    mostrarArchivo(file.name);
                }
            });

            $('#quitar-archivo').on('click', function () {
                $inp.val('');
                $sel.hide();
                $dz.show();
                $btnOk.prop('disabled', true);
            });

            // Mostrar barra de progreso al enviar
            $('#form-importar').on('submit', function () {
                $('#imp-progress').show();
                $btnOk.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Procesando…');
            });

            // ════════════════════════════════════════
            //  AUTO-CÓDIGO
            // ════════════════════════════════════════
            <?php if ($modulo === 'inventario' && $accion === 'crear'): ?>
                $('input[name="nombre"]').on('blur', function () {
                    var $c = $('input[name="codigo"]');
                    if ($c.val() === '') {
                        var s = $(this).val().toUpperCase().replace(/[^A-Z0-9 ]/g, '').trim()
                            .split(' ').slice(0, 2).join('-');
                        if (s) $c.val('PROD-' + s + '-' + Math.floor(Math.random() * 100));
                    }
                });
            <?php endif; ?>

            // Tooltips y flash
            $('[title]').tooltip({ placement: 'top', trigger: 'hover' });
            setTimeout(function () { $('.alert-success,.alert-warning').fadeOut(500); }, 3500);
        });
    </script>
</body>

</html>