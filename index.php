<?php
session_start();

// CLASS USER AND PELANGGAN
class User {
    public function __construct(
        protected string $nama, 
        protected string $noHp
    ) {
        if (empty(trim($this->nama))) {
            throw new Exception("Nama tidak boleh kosong.");
        }
        
        if (strlen($this->noHp) < 10) {
            throw new Exception("Nomor HP minimal 10 digit.");
        }
    }

    public function getNama(): string { return $this->nama; }
    public function getNoHp(): string { return $this->noHp; }
    public function getStatus(): string { return "User"; }
}

class Pelanggan extends User {
    private int $poin = 0;

    public function getStatus(): string { return "Pelanggan"; }
    public function getPoin(): int { return $this->poin; }
    
    public function tambahPoin(float $totalBayar): void {
        $this->poin += (int) floor($totalBayar / 10000);
    }
}


//CLASS LAYANAN
class Layanan {
    private static array $daftar = [
        'GoRide Reguler'   => 2500,
        'GoRide Prioritas' => 3000,
        'GoCar'            => 4500,
        'GoCar XL'         => 6000,
        'GoFood'           => 2000,
    ];
    private string $jenis;
    private float $tarif;

    public function __construct(string $jenis) {
        if (!isset(self::$daftar[$jenis])) {
            throw new Exception("Jenis layanan tidak valid.");
        }
        $this->jenis = $jenis;
        $this->tarif = self::$daftar[$jenis];
    }
    public static function getDaftar(): array { return self::$daftar; }
    public function getJenisLayanan(): string { return $this->jenis; }
    public function getTarif(): float { return $this->tarif; }
}


//CLASS VOUCHER
class Voucher {
    private static array $daftar = ['HEMAT10' => 10, 'HEMAT20' => 20, 'HEMAT30' => 30];
    private string $kode;
    private float $diskonPersen;

    public function __construct(string $kode) {
        $kodeUpper = (trim($kode));
        if (!isset(self::$daftar[$kodeUpper])) {
            throw new Exception("Kode voucher tidak valid.");
        }
        $this->kode = $kodeUpper;
        $this->diskonPersen = self::$daftar[$kodeUpper];
    }
    public static function getDaftar(): array { return self::$daftar; }
    public function getKode(): string { return $this->kode; }
    public function hitungDiskon(float $subtotal): float {
        return $subtotal * ($this->diskonPersen / 100);
    }
}


//CLASS PEMBAYARAN 
class Pembayaran {
    public function getMetode(): string { return "Umum"; }
    public function getBiayaAdmin(): float { return 0; }
}

class EWallet extends Pembayaran {
    public function getMetode(): string { return "E-Wallet"; }
    public function getBiayaAdmin(): float { return 1000; }
}

class TransferBank extends Pembayaran {
    public function getMetode(): string { return "Transfer Bank"; }
    public function getBiayaAdmin(): float { return 2500; }
}

class Cash extends Pembayaran {
    public function getMetode(): string { return "Cash"; }
    public function getBiayaAdmin(): float { return 0; }
}

// CLASS TRANSAKSI
class Transaksi {
    private static int $totalTransaksi = 0;

    private Pelanggan $pelanggan;
    private Layanan $layanan;
    private Pembayaran $pembayaran;
    private ?Voucher $voucher;
    private float $jarak;

    public function __construct(Pelanggan $p, Layanan $l, Pembayaran $pm, ?Voucher $v, float $jarak) {
        if ($jarak <= 0) {
            throw new Exception("Jarak harus lebih besar dari 0 km.");
        }
        
        $this->pelanggan = $p;
        $this->layanan = $l;
        $this->pembayaran = $pm;
        $this->voucher = $v;
        $this->jarak = $jarak;

        self::$totalTransaksi++;
        // Berikan poin 
        $this->pelanggan->tambahPoin($this->hitungTotal());
    }

    public function hitungSubtotal(): float { return $this->jarak * $this->layanan->getTarif(); }
    public function hitungDiskonMember(): float { return ($this->hitungSubtotal() > 50000) ? $this->hitungSubtotal() * 0.05 : 0; }
    public function hitungDiskonVoucher(): float { return $this->voucher ? $this->voucher->hitungDiskon($this->hitungSubtotal()) : 0; }
    public function hitungBiayaAdmin(): float { return $this->pembayaran->getBiayaAdmin(); }
    
    public function hitungTotal(): float {
        $bersih = $this->hitungSubtotal() - $this->hitungDiskonMember() - $this->hitungDiskonVoucher();
        return max(0, $bersih) + $this->hitungBiayaAdmin();
    }

    public static function getTotalTransaksi(): int { return self::$totalTransaksi; }

    public function getRingkasan(): array {
        return [
            'nama' => $this->pelanggan->getNama(),
            'noHp' => $this->pelanggan->getNoHp(),
            'layanan' => $this->layanan->getJenisLayanan(),
            'tarif' => $this->layanan->getTarif(),
            'jarak' => $this->jarak,
            'subtotal' => $this->hitungSubtotal(),
            'diskonMember' => $this->hitungDiskonMember(),
            'diskonVoucher' => $this->hitungDiskonVoucher(),
            'voucherKode' => $this->voucher ? $this->voucher->getKode() : '',
            'metode' => $this->pembayaran->getMetode(),
            'admin' => $this->hitungBiayaAdmin(),
            'total' => $this->hitungTotal(),
            'poin' => $this->pelanggan->getPoin(),
        ];
    }
}

// Format Rupiah
function rupiah(float $angka): string { return 'Rp ' . number_format($angka, 0, ',', '.'); }

// Prosesnya
$result = null; $error = null;
$layananList = Layanan::getDaftar();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $pelanggan = new Pelanggan($_POST['nama'] ?? '', $_POST['noHp'] ?? '');
        $layanan   = new Layanan($_POST['layanan'] ?? '');
        $jarak     = (float)($_POST['jarak'] ?? 0);
        
        $pembayaran = match($_POST['metode_pembayaran'] ?? '') {
            'ewallet'  => new EWallet(),
            'transfer' => new TransferBank(),
            'cash'     => new Cash(),
            default    => throw new Exception("Metode pembayaran tidak valid.")
        };

        $kodeVouch = trim($_POST['voucher'] ?? '');
        $voucher   = !empty($kodeVouch) ? new Voucher($kodeVouch) : null;

        $transaksi = new Transaksi($pelanggan, $layanan, $pembayaran, $voucher, $jarak);
        
        $_SESSION['result'] = $transaksi->getRingkasan();
        header('Location: ' . $_SERVER['PHP_SELF']);
        exit;
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

if (isset($_SESSION['result'])) {
    $result = $_SESSION['result'];
    unset($_SESSION['result']);
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Ojek Online Premium</title>
    <style>
       body {
            font-family: sans-serif;
            background: #5d779f;
            margin: 40px;
            display: flex;
            justify-content: center;
        }

       .container { 
            display: flex; 
            flex-direction: row; 
            justify-content: center;
            align-items: flex-start; 
            gap: 20px;
            width: 100%;
            max-width: 1000px;  
        }   

        .card { 
            background: white; 
            padding: 35px; 
            border-radius: 10px; 
            box-shadow: 0 4px 10px rgba(0,0,0,0.05); 
            width: 100%; 
            max-width: 500px; 
        }

        label { 
            display: block; 
            margin-top: 12px; 
            font-weight: bold; 
            font-size: 14px; 
        }

        input, select, button { 
            width: 100%; 
            padding: 10px; 
            margin-top: 5px; 
            box-sizing: border-box; 
            border: 1px solid #ddd; 
            border-radius: 5px; 
        }

        button { 
            background: #1d5592; 
            color: white; 
            font-weight: bold; 
            margin-top: 20px; 
            cursor: pointer; 
            border: none; 
        }

        button:hover { 
            background: #5c88b4;
        }

        .error { 
            color: #dc3545;
            background: #f8d7da; 
            padding: 10px; 
            border-radius: 5px; 
            margin-top: 10px; 
            font-size: 14px; 
        }
    </style>
</head>
<body>

<div class="container">
    <div class="card">
        <h1>Ojek Online Premium</h1>
        <?php if ($error): ?><div class="error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
        
        <form method="POST">
            <label>Nama Lengkap</label>
            <input type="text" name="nama" placeholder="Masukkan nama" required>

            <label>Nomor HP</label>
            <input type="number" name="noHp" placeholder="Minimal 10 digit angka" required>

            <label>Jenis Layanan</label>
            <select name="layanan" required>
                <option value="">-- Pilih Layanan --</option>
                <?php foreach ($layananList as $jenis => $tarif): ?>
                    <option value="<?= $jenis ?>"><?= $jenis ?> (<?= rupiah($tarif) ?>/km)</option>
                <?php endforeach; ?>
            </select>

            <label>Jarak Tempuh (km)</label>
            <input type="text" name="jarak" required>

            <label>Metode Pembayaran</label>
            <select name="metode_pembayaran" required>
                <option value="">-- Pilih Pembayaran --</option>
                <option value="ewallet">E-Wallet</option>
                <option value="transfer">Transfer Bank</option>
                <option value="cash">Tunai</option>
            </select>

            <label>Kode Voucher</label>
            <input type="text" name="voucher">

            <button type="submit">Pesan Sekarang</button>
        </form>
    </div>

    <?php if ($result): ?>
    <div class="card" style="max-width: 400px;">
        <h1>Struk Transaksi</h1>
        <table>
            <tr><td>Nama Pelanggan</td><td>:</td><td><strong><?= htmlspecialchars($result['nama']) ?></strong></td></tr>
            <tr><td>No. HP</td><td>:</td><td><?= htmlspecialchars($result['noHp']) ?></td></tr>
            <tr><td>Layanan</td><td>:</td><td><?= htmlspecialchars($result['layanan']) ?></td></tr>
            <tr><td>Jarak Tempuh</td><td>:</td><td><?= $result['jarak'] ?> km</td></tr>
            <tr><td>Subtotal</td><td>:</td><td><?= rupiah($result['subtotal']) ?></td></tr>
            
            <?php if ($result['diskonMember'] > 0): ?>
                <tr style="color: red;"><td>Diskon Member</td><td>:</td><td>- <?= rupiah($result['diskonMember']) ?></td></tr>
            <?php endif; ?>
            
            <?php if ($result['diskonVoucher'] > 0): ?>
                <tr style="color: red;"><td>Voucher</td><td>:</td><td>- <?= rupiah($result['diskonVoucher']) ?></td></tr>
            <?php endif; ?>
            
            <tr><td>Metode Bayar</td><td>:</td><td><?= $result['metode'] ?></td></tr>
            <tr style="color: #2a9e4f;"><td>Biaya Admin</td><td>:</td><td>+ <?= rupiah($result['admin']) ?></td></tr>
            <tr class="total-row"><td>TOTAL</td><td>:</td><td style="color: #393b3a;"><?= rupiah($result['total']) ?></td></tr>
        </table>

        <div class="badge">
            Reward: <strong><?= $result['poin'] ?> Poin</strong> <br>
        </div>
    </div>
    <?php endif; ?>
</div>

</body>
</html>
