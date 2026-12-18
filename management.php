<?php
session_start();
require_once __DIR__.'/config/database.php';
require_once __DIR__.'/config/helpers.php';
if (empty($_SESSION['rpl_csrf'])) $_SESSION['rpl_csrf']=bin2hex(random_bytes(24));
$tab=$_GET['tab']??'dashboard';
$allowed=['dashboard','employees','projects','bon','payroll','reports'];
if (!in_array($tab,$allowed,true)) $tab='dashboard';
$month=max(1,min(12,(int)($_GET['month']??date('n'))));
$year=max(2020,min(2100,(int)($_GET['year']??date('Y'))));
$months=['','Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
function money($n){return 'Rp'.number_format((float)$n,0,',','.');}
function back($tab,$month,$year){header('Location: management.php?tab='.urlencode($tab).'&month='.$month.'&year='.$year);exit;}
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
 try {
  if (!hash_equals($_SESSION['rpl_csrf'],$_POST['csrf']??'')) throw new Exception('Token keamanan tidak valid.');
  $act=$_POST['action']??'';
  if ($act==='spreadsheet-import') {
   require_once __DIR__.'/config/spreadsheet.php';
   $count=rpl_import($pdo,$tab,$month,$year,$_FILES['sheet']??null);
   $_SESSION['rpl_notice']="Berhasil mengimpor {$count} baris.";
  } elseif ($act==='project-add') {
   $name=trim($_POST['name']??'');if ($name==='') throw new Exception('Nama proyek wajib diisi.');
   $stmt=$pdo->prepare('INSERT INTO projects (name,location,start_date,end_date,status) VALUES (?,?,?,?,?)');
   $stmt->execute([$name,trim($_POST['location']??''),$_POST['start_date']?:null,$_POST['end_date']?:null,$_POST['status']??'Aktif']);
  } elseif ($act==='project-status') {
   $stmt=$pdo->prepare('UPDATE projects SET status=? WHERE id=?');$stmt->execute([$_POST['status'],(int)$_POST['id']]);
  } elseif ($act==='employee-details') {
   $stmt=$pdo->prepare('UPDATE employees SET phone=?,role=? WHERE id=?');$stmt->execute([trim($_POST['phone']??''),trim($_POST['role']??'Tukang'),(int)$_POST['id']]);
  } elseif ($act==='assignment-add') {
   $employee=(int)($_POST['employee_id']??0);$project=(int)($_POST['project_id']??0);$start=$_POST['start_date']??'';$end=$_POST['end_date']?:null;
   if (!$employee||!$project||!$start||($end&&$end<$start)) throw new Exception('Penugasan tidak valid.');
   $stmt=$pdo->prepare('SELECT COUNT(*) FROM project_assignments WHERE employee_id=? AND start_date <= COALESCE(?,\'9999-12-31\') AND COALESCE(end_date,\'9999-12-31\') >= ?');
   $stmt->execute([$employee,$end,$start]);if ($stmt->fetchColumn()) throw new Exception('Tanggal penugasan bentrok dengan penugasan lain untuk karyawan ini.');
   $stmt=$pdo->prepare('INSERT INTO project_assignments (employee_id,project_id,start_date,end_date) VALUES (?,?,?,?)');$stmt->execute([$employee,$project,$start,$end]);
  } elseif ($act==='assignment-delete') {
   $stmt=$pdo->prepare('DELETE FROM project_assignments WHERE id=?');$stmt->execute([(int)$_POST['id']]);
  } elseif ($act==='bon-add') {
   $amount=(float)($_POST['amount']??0);if ($amount==0) throw new Exception('Nominal tidak boleh nol.');
   $stmt=$pdo->prepare('INSERT INTO bon_transactions (employee_id,trx_date,amount,note) VALUES (?,?,?,?)');
   $stmt->execute([(int)$_POST['employee_id'],$_POST['trx_date'],$amount,trim($_POST['note']??'')]);
  } else throw new Exception('Aksi tidak dikenal.');
  back($tab,$month,$year);
 } catch(Throwable $ex) {$error=$ex->getMessage();}
}
$employees=$pdo->query('SELECT * FROM employees WHERE is_active=1 ORDER BY name')->fetchAll();
$projects=$pdo->query('SELECT * FROM projects ORDER BY id DESC')->fetchAll();
$assignments=$pdo->query('SELECT a.*,e.name AS employee_name,p.name AS project_name FROM project_assignments a JOIN employees e ON e.id=a.employee_id JOIN projects p ON p.id=a.project_id ORDER BY a.start_date DESC,a.id DESC')->fetchAll();
$bon=$pdo->query('SELECT b.*,e.name FROM bon_transactions b JOIN employees e ON e.id=b.employee_id ORDER BY b.trx_date DESC,b.id DESC LIMIT 200')->fetchAll();
$start=sprintf('%04d-%02d-01',$year,$month);$end=date('Y-m-t',strtotime($start));
$settings=$pdo->prepare('SELECT overtime_rate FROM monthly_settings WHERE month=? AND year=?');$settings->execute([$month,$year]);$overtimeRate=(float)($settings->fetchColumn()?:0);
$paySql='SELECT e.id,e.name,e.role,e.daily_rate,COALESCE(a.days_worked,0) AS days_worked,COALESCE(x.overtime,0) AS overtime,COALESCE(x.debt,0) AS debt FROM employees e LEFT JOIN (SELECT employee_id,SUM(CASE WHEN status=\'1\' THEN 1 WHEN status=\'0.5\' THEN 0.5 ELSE 0 END) AS days_worked FROM attendances WHERE attendance_date BETWEEN ? AND ? GROUP BY employee_id) a ON a.employee_id=e.id LEFT JOIN monthly_extras x ON x.employee_id=e.id AND x.month=? AND x.year=? WHERE e.is_active=1 ORDER BY e.name';
$stmt=$pdo->prepare($paySql);$stmt->execute([$start,$end,$month,$year]);$payroll=$stmt->fetchAll();
$totalDays=$totalPay=$totalBon=$totalOvertime=0;
foreach($payroll as &$r){$r['gross']=$r['days_worked']*$r['daily_rate']+$r['overtime']*$overtimeRate;$r['net']=$r['gross']-$r['debt'];$totalDays+=$r['days_worked'];$totalPay+=$r['net'];$totalBon+=$r['debt'];$totalOvertime+=$r['overtime'];}unset($r);
$costSql="SELECT p.name AS project_name, SUM(CASE WHEN a.status='1' THEN 1 WHEN a.status='0.5' THEN 0.5 ELSE 0 END) AS workdays, SUM(CASE WHEN a.status='1' THEN 1 WHEN a.status='0.5' THEN 0.5 ELSE 0 END * e.daily_rate) AS labor_cost FROM attendances a JOIN employees e ON e.id=a.employee_id JOIN project_assignments pa ON pa.employee_id=a.employee_id AND a.attendance_date BETWEEN pa.start_date AND COALESCE(pa.end_date,'9999-12-31') JOIN projects p ON p.id=pa.project_id WHERE a.attendance_date BETWEEN ? AND ? GROUP BY p.id,p.name ORDER BY labor_cost DESC";
$stmt=$pdo->prepare($costSql);$stmt->execute([$start,$end]);$costs=$stmt->fetchAll();
$assignedCost=array_sum(array_column($costs,'labor_cost'));
$allBase=0;foreach($payroll as $r)$allBase+=$r['days_worked']*$r['daily_rate'];
if (isset($_GET['download']) && $_GET['download']==='xlsx') {
 require_once __DIR__.'/config/spreadsheet.php';
 rpl_export($tab,$month,$year,$employees,$projects,$assignments,$bon,$payroll,$costs,$overtimeRate);
}
if (isset($_GET['download']) && $_GET['download']==='csv' && in_array($tab,['payroll','reports'],true)) {
 header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="absen-'.$tab.'-'.$year.'-'.$month.'.csv"');
 $f=fopen('php://output','w');fwrite($f,"\xEF\xBB\xBF");fputcsv($f,['Karyawan','Hari Kerja','Upah Harian','Lembur (jam)','Tarif Lembur','Bon Dipotong','Gaji Bersih']);
 foreach($payroll as $r)fputcsv($f,[$r['name'],$r['days_worked'],$r['daily_rate'],$r['overtime'],$overtimeRate,$r['debt'],$r['net']]);fclose($f);exit;
}
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>ABSEN • Manajemen</title><link rel="stylesheet" href="assets/css/style.css"><style>
.rpl-wrap{max-width:1250px;margin:24px auto;padding:0 18px}.rpl-title{margin:0 0 18px}.rpl-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:14px;margin-bottom:18px}.rpl-card{background:white;border:1px solid #e5e7eb;border-radius:12px;padding:18px;box-shadow:0 2px 8px #00000008}.rpl-card strong{display:block;font-size:24px;margin-top:8px}.rpl-card h3{margin:0 0 15px}.rpl-card label{display:block;font-size:13px;margin:10px 0 4px}.rpl-card input,.rpl-card select{width:100%;padding:9px;border:1px solid #cbd5e1;border-radius:7px;box-sizing:border-box}.rpl-card button,.rpl-btn{background:#175cd3;color:white;border:0;border-radius:8px;padding:10px 14px;cursor:pointer;text-decoration:none;display:inline-block;margin-top:12px}.rpl-muted{color:#667085;font-size:13px}.rpl-table{width:100%;border-collapse:collapse;font-size:14px}.rpl-table th,.rpl-table td{padding:10px;text-align:left;border-bottom:1px solid #eee}.rpl-table th{background:#f8fafc}.rpl-scroll{overflow-x:auto}.rpl-formgrid{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px}.rpl-formgrid button{align-self:end}.rpl-alert{background:#fff1f2;color:#9f1239;padding:12px;border-radius:8px;margin:12px 0}.rpl-period{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:16px}.rpl-period select{padding:8px;border:1px solid #cbd5e1;border-radius:8px}.rpl-actions{display:flex;gap:10px;flex-wrap:wrap}.rpl-actions a{color:#fff;-webkit-text-fill-color:#fff}.rpl-actions a:visited,.rpl-actions a:hover{color:#fff;-webkit-text-fill-color:#fff}.rpl-inline{display:flex;gap:6px;align-items:center}.rpl-inline input{max-width:130px}.rpl-inline button{margin:0}.rpl-note{padding:12px;border-left:3px solid #175cd3;background:#eff6ff;font-size:13px;margin:16px 0}@media print{.rpl-nav,.rpl-period,.rpl-btn,.rpl-formgrid,.rpl-inline button,.rpl-toolbar,.rpl-import{display:none!important}.rpl-card{box-shadow:none}}
.rpl-toolbar{margin-bottom:18px}.rpl-toolbar .rpl-actions{margin:12px 0}.rpl-import{display:flex;align-items:center;gap:12px;flex-wrap:wrap}.rpl-import input{width:auto;max-width:280px}.rpl-import button{margin:0}.rpl-toolbar .rpl-btn{margin-top:0}</style></head><body>
<header class="topbar"><div><h1>ABSEN</h1><p>Manajemen tenaga kerja & proyek</p></div></header>
<nav class="rpl-nav"><a href="index.php">Absensi</a><?php foreach(['dashboard'=>'Dashboard','employees'=>'Karyawan','projects'=>'Proyek','bon'=>'Riwayat Bon','payroll'=>'Penggajian','reports'=>'Laporan'] as $key=>$label): ?><a class="<?= $tab===$key?'active':'' ?>" href="management.php?tab=<?=e($key)?>&month=<?=$month?>&year=<?=$year?>"><?=e($label)?></a><?php endforeach ?></nav>
<main class="rpl-wrap"><h2 class="rpl-title"><?=e(['dashboard'=>'Dashboard Perusahaan','employees'=>'Data Karyawan','projects'=>'Manajemen Proyek','bon'=>'Riwayat Bon Karyawan','payroll'=>'Penggajian Karyawan','reports'=>'Laporan Bulanan'][$tab])?></h2>
<?php if($error):?><div class="rpl-alert"><?=e($error)?></div><?php endif ?>
<form class="rpl-period" method="get"><input type="hidden" name="tab" value="<?=e($tab)?>"><label>Periode</label><select name="month"><?php for($m=1;$m<=12;$m++):?><option value="<?=$m?>" <?=$month===$m?'selected':''?>><?=e($months[$m])?></option><?php endfor ?></select><select name="year"><?php for($y=(int)date('Y')-3;$y<=(int)date('Y')+3;$y++):?><option value="<?=$y?>" <?=$year===$y?'selected':''?>><?=$y?></option><?php endfor ?></select><button class="rpl-btn">Tampilkan</button></form>
<?php if($tab!=='dashboard'): ?>
<section class="rpl-card rpl-toolbar">
  <div><strong>Dokumen <?=e(['employees'=>'Karyawan','projects'=>'Proyek','bon'=>'Riwayat Bon','payroll'=>'Penggajian','reports'=>'Laporan'][$tab])?></strong><p class="rpl-muted">Cetak atau unduh data. Import Excel (.xlsx) / CSV untuk memperbarui data sesuai format template.</p></div>
  <div class="rpl-actions"><button type="button" class="rpl-btn" onclick="window.print()">🖨 Print / PDF</button><a class="rpl-btn rpl-export-btn" href="?tab=<?=e($tab)?>&month=<?=$month?>&year=<?=$year?>&download=xlsx">⬇ Export Excel (.xlsx)</a><a class="rpl-btn" href="?tab=<?=e($tab)?>&month=<?=$month?>&year=<?=$year?>&download=xlsx&template=1">⬇ Template Import</a></div>
  <form method="post" enctype="multipart/form-data" class="rpl-import" onsubmit="return confirm('Import akan menambahkan atau memperbarui data sesuai kolom ID. Lanjutkan?')"><input type="hidden" name="csrf" value="<?=e($_SESSION['rpl_csrf'])?>"><input type="hidden" name="action" value="spreadsheet-import"><label>Import Excel / CSV <input type="file" name="sheet" accept=".xlsx,.csv" required></label><button class="rpl-btn" type="submit">⬆ Import File</button></form>
  <p class="rpl-muted">Untuk Penggajian/Laporan, import hanya memperbarui <b>lembur dan potongan bon</b> berdasarkan ID karyawan dan periode yang dipilih; nilai gaji dihitung otomatis. Untuk Riwayat Bon, import menambahkan transaksi baru (bisa duplikat jika file sama diimpor berulang).</p>
</section>
<?php endif ?>
<?php if(!empty($_SESSION['rpl_notice'])): ?><div class="rpl-note"><?=e($_SESSION['rpl_notice'])?></div><?php unset($_SESSION['rpl_notice']); endif ?>
<?php if($tab==='dashboard'): ?>
<div class="rpl-grid"><div class="rpl-card">Karyawan aktif<strong><?=count($employees)?></strong></div><div class="rpl-card">Proyek aktif<strong><?=count(array_filter($projects,fn($p)=>$p['status']==='Aktif'))?></strong></div><div class="rpl-card">Hari kerja tercatat<strong><?=number_format($totalDays,1,',','.')?></strong></div><div class="rpl-card">Estimasi gaji bersih<strong><?=money($totalPay)?></strong></div><div class="rpl-card">Bon dipotong bulan ini<strong><?=money($totalBon)?></strong></div><div class="rpl-card">Total jam lembur<strong><?=number_format($totalOvertime,1,',','.')?></strong></div></div>
<div class="rpl-card"><h3>Ringkasan biaya proyek</h3><p class="rpl-muted">Biaya upah dasar dihitung dari absensi yang tanggalnya masuk penugasan proyek. Lembur dan bon tidak dialokasikan ke proyek.</p><div class="rpl-scroll"><table class="rpl-table"><tr><th>Proyek</th><th>Hari kerja</th><th>Upah dasar</th></tr><?php foreach($costs as $c):?><tr><td><?=e($c['project_name'])?></td><td><?=e($c['workdays'])?></td><td><?=money($c['labor_cost'])?></td></tr><?php endforeach ?></table></div><p class="rpl-muted">Upah dasar belum teralokasi: <?=money(max(0,$allBase-$assignedCost))?></p></div>
<?php elseif($tab==='employees'): ?>
<div class="rpl-card"><h3>Data karyawan</h3><p class="rpl-muted">Tambah nama dan tarif harian dari halaman <a href="index.php">Absensi</a>. Di sini lu bisa melengkapi jabatan dan nomor HP.</p><div class="rpl-scroll"><table class="rpl-table"><tr><th>Nama</th><th>Tarif/hari</th><th>Jabatan & kontak</th></tr><?php foreach($employees as $emp):?><tr><td><?=e($emp['name'])?></td><td><?=money($emp['daily_rate'])?></td><td><form method="post" class="rpl-inline"><input type="hidden" name="csrf" value="<?=e($_SESSION['rpl_csrf'])?>"><input type="hidden" name="action" value="employee-details"><input type="hidden" name="id" value="<?=$emp['id']?>"><input name="role" value="<?=e($emp['role'])?>" placeholder="Jabatan" required><input name="phone" value="<?=e($emp['phone'])?>" placeholder="No HP"><button class="rpl-btn">Simpan</button></form></td></tr><?php endforeach ?></table></div></div>
<?php elseif($tab==='projects'): ?>
<div class="rpl-card"><h3>Tambah proyek</h3><form method="post" class="rpl-formgrid"><input type="hidden" name="csrf" value="<?=e($_SESSION['rpl_csrf'])?>"><input type="hidden" name="action" value="project-add"><div><label>Nama proyek</label><input name="name" required placeholder="Plafon BSD"></div><div><label>Lokasi</label><input name="location" placeholder="Serpong"></div><div><label>Mulai</label><input name="start_date" type="date"></div><div><label>Selesai (opsional)</label><input name="end_date" type="date"></div><div><label>Status</label><select name="status"><option>Aktif</option><option>Selesai</option><option>Ditunda</option></select></div><button class="rpl-btn">Tambah Proyek</button></form></div>
<div class="rpl-card"><h3>Daftar proyek</h3><div class="rpl-scroll"><table class="rpl-table"><tr><th>Nama</th><th>Lokasi</th><th>Periode</th><th>Status</th></tr><?php foreach($projects as $pr):?><tr><td><?=e($pr['name'])?></td><td><?=e($pr['location'])?></td><td><?=e($pr['start_date'])?> – <?=e($pr['end_date'])?></td><td><form method="post" class="rpl-inline"><input type="hidden" name="csrf" value="<?=e($_SESSION['rpl_csrf'])?>"><input type="hidden" name="action" value="project-status"><input type="hidden" name="id" value="<?=$pr['id']?>"><select name="status"><?php foreach(['Aktif','Selesai','Ditunda'] as $s):?><option <?=$pr['status']===$s?'selected':''?>><?=e($s)?></option><?php endforeach ?></select><button class="rpl-btn">Ubah</button></form></td></tr><?php endforeach ?></table></div></div>
<div class="rpl-card"><h3>Penugasan karyawan ke proyek</h3><p class="rpl-muted">Satu karyawan hanya boleh punya satu penugasan pada tanggal yang sama. Absensi lama akan dihitung ke proyek jika tanggalnya masuk rentang penugasan.</p><form method="post" class="rpl-formgrid"><input type="hidden" name="csrf" value="<?=e($_SESSION['rpl_csrf'])?>"><input type="hidden" name="action" value="assignment-add"><div><label>Karyawan</label><select name="employee_id" required><?php foreach($employees as $emp):?><option value="<?=$emp['id']?>"><?=e($emp['name'])?></option><?php endforeach ?></select></div><div><label>Proyek</label><select name="project_id" required><?php foreach($projects as $pr):?><option value="<?=$pr['id']?>"><?=e($pr['name'])?></option><?php endforeach ?></select></div><div><label>Mulai</label><input name="start_date" type="date" required></div><div><label>Sampai (kosong = berjalan)</label><input name="end_date" type="date"></div><button class="rpl-btn" <?=!$employees||!$projects?'disabled':''?>>Tugaskan</button></form><div class="rpl-scroll"><table class="rpl-table"><tr><th>Karyawan</th><th>Proyek</th><th>Mulai</th><th>Sampai</th><th>Aksi</th></tr><?php foreach($assignments as $a):?><tr><td><?=e($a['employee_name'])?></td><td><?=e($a['project_name'])?></td><td><?=e($a['start_date'])?></td><td><?=e($a['end_date']?:'Berjalan')?></td><td><form method="post" onsubmit="return confirm('Hapus penugasan?')"><input type="hidden" name="csrf" value="<?=e($_SESSION['rpl_csrf'])?>"><input type="hidden" name="action" value="assignment-delete"><input type="hidden" name="id" value="<?=$a['id']?>"><button class="rpl-btn">Hapus</button></form></td></tr><?php endforeach ?></table></div></div>
<?php elseif($tab==='bon'): ?>
<div class="rpl-note"><b>Catatan:</b> Riwayat bon di halaman ini adalah buku transaksi. Agar bon terpotong dari gaji, masukkan total potongan bulan berjalan pada kolom <b>Bon</b> di halaman Absensi. Ini sengaja dipisahkan agar bon tidak terpotong dua kali.</div>
<div class="rpl-card"><h3>Catat transaksi bon</h3><form method="post" class="rpl-formgrid"><input type="hidden" name="csrf" value="<?=e($_SESSION['rpl_csrf'])?>"><input type="hidden" name="action" value="bon-add"><div><label>Karyawan</label><select name="employee_id"><?php foreach($employees as $emp):?><option value="<?=$emp['id']?>"><?=e($emp['name'])?></option><?php endforeach ?></select></div><div><label>Tanggal</label><input type="date" name="trx_date" value="<?=date('Y-m-d')?>" required></div><div><label>Nominal (+ bon / - pengembalian)</label><input type="number" name="amount" step="1000" required></div><div><label>Keterangan</label><input name="note" placeholder="Bon makan / pengembalian"></div><button class="rpl-btn">Simpan Transaksi</button></form></div>
<div class="rpl-card"><h3>200 transaksi terakhir</h3><div class="rpl-scroll"><table class="rpl-table"><tr><th>Tanggal</th><th>Karyawan</th><th>Nominal</th><th>Keterangan</th></tr><?php foreach($bon as $b):?><tr><td><?=e($b['trx_date'])?></td><td><?=e($b['name'])?></td><td><?=money($b['amount'])?></td><td><?=e($b['note'])?></td></tr><?php endforeach ?></table></div></div>
<?php elseif($tab==='payroll'||$tab==='reports'): ?>

<div class="rpl-grid"><div class="rpl-card">Total hari kerja<strong><?=number_format($totalDays,1,',','.')?></strong></div><div class="rpl-card">Total lembur<strong><?=number_format($totalOvertime,1,',','.')?> jam</strong></div><div class="rpl-card">Potongan bon<strong><?=money($totalBon)?></strong></div><div class="rpl-card">Total pembayaran<strong><?=money($totalPay)?></strong></div></div>
<div class="rpl-card"><h3>Rekap penggajian — <?=e($months[$month])?> <?=$year?></h3><p class="rpl-muted">Perhitungan: hari kerja × tarif harian + jam lembur × tarif lembur − bon yang diinput pada absensi. Angka ini estimasi, bukan bukti pembayaran.</p><div class="rpl-scroll"><table class="rpl-table"><tr><th>Karyawan</th><th>Hari</th><th>Tarif</th><th>Lembur</th><th>Gaji kotor</th><th>Potongan bon</th><th>Gaji bersih</th><th>Cetak</th></tr><?php foreach($payroll as $r):?><tr><td><?=e($r['name'])?></td><td><?=e($r['days_worked'])?></td><td><?=money($r['daily_rate'])?></td><td><?=e($r['overtime'])?> jam</td><td><?=money($r['gross'])?></td><td><?=money($r['debt'])?></td><td><b><?=money($r['net'])?></b></td><td><a href="slip.php?id=<?=$r['id']?>&month=<?=$month?>&year=<?=$year?>" target="_blank">Slip</a></td></tr><?php endforeach ?></table></div></div>
<?php if($tab==='reports'):?><div class="rpl-card"><h3>Biaya tenaga kerja per proyek</h3><p class="rpl-muted">Hanya upah dasar berdasarkan absensi yang memiliki penugasan proyek; belum termasuk lembur/bon.</p><div class="rpl-scroll"><table class="rpl-table"><tr><th>Proyek</th><th>Hari kerja</th><th>Upah dasar</th></tr><?php foreach($costs as $c):?><tr><td><?=e($c['project_name'])?></td><td><?=e($c['workdays'])?></td><td><?=money($c['labor_cost'])?></td></tr><?php endforeach ?></table></div><p class="rpl-muted">Upah dasar tanpa proyek: <?=money(max(0,$allBase-$assignedCost))?></p></div><?php endif ?>
<?php endif ?></main></body></html>
