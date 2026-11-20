<?php
// Standalone XLSX writer/reader using PHP ZipArchive + SimpleXML (no Composer).
function rpl_xesc($v){return htmlspecialchars((string)$v,ENT_XML1|ENT_QUOTES,'UTF-8');}
function rpl_col($n){$s='';for($n++;$n>0;$n=intdiv($n-1,26))$s=chr(65+(($n-1)%26)).$s;return $s;}
function rpl_xlsx($name,$headers,$rows){
 if(!class_exists('ZipArchive'))throw new Exception('Ekstensi PHP zip belum aktif. Aktifkan extension=zip di php.ini.');
 $tmp=tempnam(sys_get_temp_dir(),'rpl');$z=new ZipArchive();if($z->open($tmp,ZipArchive::OVERWRITE)!==true)throw new Exception('Gagal membuat Excel.');
 $z->addFromString('[Content_Types].xml','<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
 $z->addFromString('_rels/.rels','<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
 $z->addFromString('xl/workbook.xml','<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="ABSEN" sheetId="1" r:id="rId1"/></sheets></workbook>');
 $z->addFromString('xl/_rels/workbook.xml.rels','<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
 $xml='<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><sheetData>';
 foreach(array_merge([$headers],$rows) as $ri=>$row){$xml.='<row r="'.($ri+1).'">';foreach(array_values($row) as $ci=>$val){$cell=rpl_col($ci).($ri+1);if($ri>0 && is_numeric($val) && !is_string($val))$xml.='<c r="'.$cell.'"><v>'.(float)$val.'</v></c>';else $xml.='<c r="'.$cell.'" t="inlineStr"><is><t>'.rpl_xesc($val??'').'</t></is></c>';} $xml.='</row>';}
 $xml.='</sheetData></worksheet>';$z->addFromString('xl/worksheets/sheet1.xml',$xml);$z->close();
 header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');header('Content-Disposition: attachment; filename="'.$name.'.xlsx"');header('Content-Length: '.filesize($tmp));readfile($tmp);unlink($tmp);exit;
}
function rpl_export($tab,$month,$year,$employees,$projects,$assignments,$bon,$payroll,$costs,$rate){
 $template=isset($_GET['template']);$rows=[];$headers=[];
 if($tab==='employees'){$headers=['ID','Nama','Upah Harian','Jabatan','No HP'];if(!$template)foreach($employees as $e)$rows[]=[(int)$e['id'],$e['name'],(float)$e['daily_rate'],$e['role'],$e['phone']];}
 elseif($tab==='projects'){$headers=['ID','Nama Proyek','Lokasi','Tanggal Mulai','Tanggal Selesai','Status'];if(!$template)foreach($projects as $p)$rows[]=[(int)$p['id'],$p['name'],$p['location'],$p['start_date'],$p['end_date'],$p['status']];}
 elseif($tab==='bon'){$headers=['ID Karyawan','Tanggal','Nominal','Keterangan'];if(!$template)foreach($bon as $b)$rows[]=[(int)$b['employee_id'],$b['trx_date'],(float)$b['amount'],$b['note']];}
 elseif($tab==='payroll'||$tab==='reports'){$headers=['ID Karyawan','Nama','Hari Kerja','Upah Harian','Lembur Jam','Tarif Lembur','Potongan Bon','Gaji Kotor','Gaji Bersih'];if(!$template)foreach($payroll as $p)$rows[]=[(int)$p['id'],$p['name'],(float)$p['days_worked'],(float)$p['daily_rate'],(float)$p['overtime'],(float)$rate,(float)$p['debt'],(float)$p['gross'],(float)$p['net']];}
 else throw new Exception('Menu tidak mendukung Excel.');
 rpl_xlsx('ABSEN-'.($template?'template-':'').$tab.'-'.$year.'-'.str_pad($month,2,'0',STR_PAD_LEFT),$headers,$rows);
}
function rpl_read_sheet($file){
 $ext=strtolower(pathinfo($file['name'],PATHINFO_EXTENSION));if(!in_array($ext,['xlsx','csv'],true))throw new Exception('Hanya .xlsx atau .csv yang diperbolehkan.');
 if($file['error']!==UPLOAD_ERR_OK || $file['size']>2097152)throw new Exception('Upload gagal atau ukuran file melebihi 2 MB.');
 $rows=[];
 if($ext==='csv'){$h=fopen($file['tmp_name'],'r');while(($r=fgetcsv($h,0,','))!==false){$rows[]=$r;if(count($rows)>1001)break;}fclose($h);if(isset($rows[0][0]))$rows[0][0]=preg_replace('/^\xEF\xBB\xBF/','',$rows[0][0]);}
 else {
  if(!class_exists('ZipArchive')||!function_exists('simplexml_load_string'))throw new Exception('Aktifkan ekstensi PHP zip dan simplexml.');
  $z=new ZipArchive();if($z->open($file['tmp_name'])!==true)throw new Exception('File XLSX tidak valid.');
  $strings=[];$raw=$z->getFromName('xl/sharedStrings.xml');if($raw!==false){$x=simplexml_load_string($raw);if($x===false)throw new Exception('Shared strings tidak valid.');foreach($x->si as $si){$str='';foreach($si->xpath('.//main:t')?:[] as $t)$str.=(string)$t;if($str==='')$str=(string)$si->t;$strings[]=$str;}}
  $raw=$z->getFromName('xl/worksheets/sheet1.xml');$z->close();if($raw===false)throw new Exception('Sheet pertama tidak ditemukan.');$xml=simplexml_load_string($raw);if($xml===false)throw new Exception('XML Excel tidak valid.');
  foreach($xml->sheetData->row as $r){$line=[];foreach($r->c as $c){$ref=(string)$c['r'];preg_match('/^[A-Z]+/',$ref,$m);$n=0;foreach(str_split($m[0]??'A') as $ch)$n=$n*26+ord($ch)-64;$i=$n-1;if($i>30)continue;$type=(string)$c['t'];$val=$type==='inlineStr'?(string)$c->is->t:($type==='s'?($strings[(int)$c->v]??''):(string)$c->v);$line[$i]=$val;}if($line){$max=max(array_keys($line));$rows[]=array_replace(array_fill(0,$max+1,''),$line);}if(count($rows)>1001)break;}
 }
 if(count($rows)<1)throw new Exception('File kosong.');return $rows;
}
function rpl_import($pdo,$tab,$month,$year,$file){
 if(!$file)throw new Exception('Pilih file untuk diimpor.');$rows=rpl_read_sheet($file);
 $expected=['employees'=>['ID','Nama','Upah Harian','Jabatan','No HP'],'projects'=>['ID','Nama Proyek','Lokasi','Tanggal Mulai','Tanggal Selesai','Status'],'bon'=>['ID Karyawan','Tanggal','Nominal','Keterangan'],'payroll'=>['ID Karyawan','Nama','Hari Kerja','Upah Harian','Lembur Jam','Tarif Lembur','Potongan Bon','Gaji Kotor','Gaji Bersih'],'reports'=>['ID Karyawan','Nama','Hari Kerja','Upah Harian','Lembur Jam','Tarif Lembur','Potongan Bon','Gaji Kotor','Gaji Bersih']][$tab]??null;
 if(!$expected)throw new Exception('Menu ini tidak mendukung import.');
 if(array_map('trim',array_slice($rows[0],0,count($expected)))!==$expected)throw new Exception('Header kolom tidak sesuai. Download Template Import terlebih dahulu.');
 if(count($rows)>1001)throw new Exception('Maksimal 1000 baris per import.');
 $pdo->beginTransaction();$count=0;
 try{foreach(array_slice($rows,1) as $i=>$r){$r=array_pad($r,count($expected),'');if(implode('',array_map('trim',$r))==='')continue;$line=$i+2;
  if($tab==='employees'){$id=(int)$r[0];$name=trim($r[1]);if($name===''||!is_numeric($r[2])||(float)$r[2]<0)throw new Exception("Data karyawan tidak valid pada baris $line");if($id){$st=$pdo->prepare('UPDATE employees SET name=?,daily_rate=?,role=?,phone=? WHERE id=?');$st->execute([$name,$r[2],trim($r[3])?:'Tukang',trim($r[4]),$id]);if(!$st->rowCount()){$chk=$pdo->prepare('SELECT id FROM employees WHERE id=?');$chk->execute([$id]);if(!$chk->fetchColumn())throw new Exception("ID karyawan tidak ditemukan pada baris $line");}}else{$st=$pdo->prepare('INSERT INTO employees (name,daily_rate,role,phone) VALUES (?,?,?,?)');$st->execute([$name,$r[2],trim($r[3])?:'Tukang',trim($r[4])]);}}
  elseif($tab==='projects'){$id=(int)$r[0];$name=trim($r[1]);$status=trim($r[5])?:'Aktif';if($name===''||!in_array($status,['Aktif','Selesai','Ditunda'],true))throw new Exception("Proyek tidak valid pada baris $line");foreach([3,4] as $k){if($r[$k]!==''&&!preg_match('/^\d{4}-\d{2}-\d{2}$/',$r[$k]))throw new Exception("Tanggal harus YYYY-MM-DD pada baris $line");}$args=[$name,trim($r[2]),$r[3]?:null,$r[4]?:null,$status];if($id){$st=$pdo->prepare('SELECT id FROM projects WHERE id=?');$st->execute([$id]);if(!$st->fetchColumn())throw new Exception("ID proyek tidak ditemukan pada baris $line");$st=$pdo->prepare('UPDATE projects SET name=?,location=?,start_date=?,end_date=?,status=? WHERE id=?');$st->execute([...$args,$id]);}else{$st=$pdo->prepare('INSERT INTO projects (name,location,start_date,end_date,status) VALUES (?,?,?,?,?)');$st->execute($args);}}
  elseif($tab==='bon'){$id=(int)$r[0];if(!$id||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$r[1])||!is_numeric($r[2])||(float)$r[2]==0)throw new Exception("Bon tidak valid pada baris $line");$st=$pdo->prepare('INSERT INTO bon_transactions (employee_id,trx_date,amount,note) VALUES (?,?,?,?)');$st->execute([$id,$r[1],$r[2],trim($r[3])]);}
  else{$id=(int)$r[0];if(!$id||!is_numeric($r[4])||!is_numeric($r[6])||(float)$r[4]<0||(float)$r[6]<0)throw new Exception("Lembur/bon tidak valid pada baris $line");$st=$pdo->prepare('SELECT id FROM employees WHERE id=?');$st->execute([$id]);if(!$st->fetchColumn())throw new Exception("ID karyawan tidak ditemukan pada baris $line");$st=$pdo->prepare('INSERT INTO monthly_extras (employee_id,month,year,overtime,debt) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE overtime=VALUES(overtime),debt=VALUES(debt)');$st->execute([$id,$month,$year,$r[4],$r[6]]);}
  $count++;
 }$pdo->commit();return $count;
 }catch(Throwable $e){$pdo->rollBack();throw $e;}
}
