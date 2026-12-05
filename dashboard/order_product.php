<? include "../config/core.php";

   if (!$user_id) { header('location: /'); exit(); }


   	$type = @$_GET['type'];

	// $start_cdate = date('Y-m-d 06:00:00', strtotime("20.01.2025"));
	// $end_cdate = date('Y-m-d 06:00:00', strtotime("$start_cdate +1 day"));

    // if (@$_GET['time']) {
	// 	$time_sort = $_GET['time'];
	// 	$start_cdate = date('Y-m-d 06:00:00', strtotime("$time_sort"));
	// 	$end_cdate = date('Y-m-d 06:00:00', strtotime("$start_cdate +1 day"));
	// }
    // if (@$_GET['catalog']) {
	// 	$sort_catalog = $_GET['catalog'];
	// }


    // if (@$_GET['company']) {
	// 	$sort_company = $_GET['company'];
    //     $_SESSION['company'] = $_GET['company'];
	// }

    // кезең: күн / ай / жыл
    include "period.php";

    // Сатылым: тек осы компанияның, нөмірі бар, отказ емес тапсырыстары
    $sale_cond = "o.ins_dt BETWEEN '$start_cdate' and '$end_cdate' and o.company_id = '$company' and o.number is not null and o.order_status not in (5, 6, 10)";

    // точка сүзгісі
    $f_branch = intval(@$_GET['branch']);
    if ($f_branch) $sale_cond .= " and o.branch_id = '$f_branch'";
    require_once __DIR__.'/../config/pbranch.php';
    pbr::load($company); // бөлек мәзір: «Точка: барлығы» көрінісінде атау соңында (точка)
    $o_branches = [];
    $obq = db::query("select id, name from company_branch where company_id = '$company' order by number asc");
    while ($ob = mysqli_fetch_assoc($obq)) $o_branches[] = $ob;

    // тағам бойынша: саны (quantity қосындысы) және сомасы
    $cashboxp = db::query("select p.product_id, max(p.price) price, SUM(p.quantity) AS quantity, SUM(p.quantity * p.price) AS total
        from retail_orders_products p inner join retail_orders o on o.id = p.order_id
        where $sale_cond GROUP BY p.product_id order by quantity desc");

    // каталог бойынша
    $cat_sum = [];
    $cq = db::query("select pr.catalog_id, SUM(p.quantity) AS quantity, SUM(p.quantity * p.price) AS total
        from retail_orders_products p inner join retail_orders o on o.id = p.order_id inner join product pr on pr.id = p.product_id
        where $sale_cond GROUP BY pr.catalog_id");
    while ($r = mysqli_fetch_assoc($cq)) $cat_sum[$r['catalog_id']] = $r;
    $all_qn = 0; $all_total = 0;
    foreach ($cat_sum as $r) { $all_qn += $r['quantity']; $all_total += $r['total']; }

    // Точкалар бойынша сатылым (2+ точка болса): кезең сүзгісімен, точка сүзгісінсіз — бәрі көрінеді, таңдалғаны белгіленеді.
    // Негізгі үлес — тапсырыс санымен, сома үлесі қосымша
    $br_sale = [];
    if (count($o_branches) > 1) {
        $br_cond = "o.ins_dt BETWEEN '$start_cdate' and '$end_cdate' and o.company_id = '$company' and o.number is not null and o.order_status not in (5, 6, 10)";
        foreach ($o_branches as $ob) $br_sale[(int)$ob['id']] = ['name' => $ob['name'], 'cnt' => 0, 'qn' => 0, 'total' => 0];
        $bq = db::query("select o.branch_id, count(*) cnt, coalesce(sum(o.total), 0) total from retail_orders o where $br_cond group by o.branch_id");
        while ($bq && $r = mysqli_fetch_assoc($bq)) if (isset($br_sale[(int)$r['branch_id']])) { $br_sale[(int)$r['branch_id']]['cnt'] = (int)$r['cnt']; $br_sale[(int)$r['branch_id']]['total'] = (int)$r['total']; }
        $bq = db::query("select o.branch_id, sum(p.quantity) qn from retail_orders_products p inner join retail_orders o on o.id = p.order_id where $br_cond group by o.branch_id");
        while ($bq && $r = mysqli_fetch_assoc($bq)) if (isset($br_sale[(int)$r['branch_id']])) $br_sale[(int)$r['branch_id']]['qn'] = (int)$r['qn'];
    }
    $bs_cnt = array_sum(array_column($br_sale, 'cnt')); $bs_qn = array_sum(array_column($br_sale, 'qn')); $bs_total = array_sum(array_column($br_sale, 'total'));
    $number = 0;



	// site setting
	$menu_name = 'order_product';
    $page_name = 'Көрсеткіштер';
	$site_set['view_dt'] = 1;
	$css = ['order_product'];
	$js = ['order_product'];
?>
<? include "../block/header.php"; ?>

	<div class="bl_c">
        
		<? include "aheader.php"; ?>

	</div>

	<? if ($br_sale): ?>
	<div class="">
        <div class="bl_c">
            <div class="uc_u">
                <div class="uc_uh">
                    <div class="uc_uhn">
                        <div class="uc_uh_number">#</div>
                        <div class="uc_uh_name"><?=t::w('br:Branches', 'Точкалар')?></div>
                        <div class="uc_uh_other"><?=t::w('op:Orders', 'Тапсырыс саны')?></div>
                        <div class="uc_uh_other">Сатылым саны</div>
                        <div class="uc_uh_other">Жалпы суммасы</div>
                        <div class="uc_uh_other">Үлесі</div>
                    </div>
                </div>
                <div class="uc_uc">
                    <? $bn = 0; foreach ($br_sale as $bid => $b): $bn++; $pc = $bs_cnt ? round($b['cnt'] * 100 / $bs_cnt) : 0; $ps = $bs_total ? round($b['total'] * 100 / $bs_total) : 0; ?>
                        <div class="uc_ui<?=($f_branch == $bid ? ' op_br_act' : '')?>">
                            <div class="uc_uil">
                                <div class="uc_ui_number"><?=$bn?></div>
                                <div class="uc_uiln"><div class="uc_uinu"><div class="uc_ui_name"><i class="fal fa-store"></i> <?=htmlspecialchars($b['name'])?></div></div></div>
                                <div class="uc_uin_other"><b><?=$b['cnt']?></b> <?=t::w('op:orders short', 'тапсырыс')?></div>
                                <div class="uc_uin_other"><b><?=$b['qn']?></b> шт</div>
                                <div class="uc_uin_other fr_price"><?=$b['total']?></div>
                                <div class="uc_uin_other op_pc"><b><?=$pc?>%</b><small title="<?=t::h('op:sum share', 'Сомадағы үлесі')?>"><?=$ps?>% ₸</small><span class="op_bar"><i style="width:<?=$pc?>%"></i></span></div>
                            </div>
                        </div>
                    <? endforeach ?>
                    <div class="uc_ui op_total">
                        <div class="uc_uil">
                            <div class="uc_ui_number"></div>
                            <div class="uc_uiln"><div class="uc_uinu"><div class="uc_ui_name"><b>Барлығы</b></div></div></div>
                            <div class="uc_uin_other"><b><?=$bs_cnt?></b> <?=t::w('op:orders short', 'тапсырыс')?></div>
                            <div class="uc_uin_other"><b><?=$bs_qn?></b> шт</div>
                            <div class="uc_uin_other fr_price"><b><?=$bs_total?></b></div>
                            <div class="uc_uin_other">100%</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
	<? endif ?>

	<div class="">
        <div class="bl_c">
            <div class="uc_u">
        
                <div class="uc_uh">
                    <div class="uc_uhn">
                        <div class="uc_uh_number">#</div>
                        <div class="uc_uh_name">Каталог атауы</div>
                        <div class="uc_uh_other">Тағам саны</div>
                        <div class="uc_uh_other">Сатылым саны</div>
                        <div class="uc_uh_other">Жалпы суммасы</div>
                        <div class="uc_uh_other">Үлесі</div>
                    </div>
                </div>
                <div class="uc_uc">
                    <? $catl = db::query("select * from product_catalog where company_id = '$company' and type = 'main' and (arh is null or arh = 0) order by ".pbr::cat_order()); ?>
                    <? $number = 0; ?>
                    <? while ($catl_d = mysqli_fetch_assoc($catl)): ?>
                        <?
                            $number++;
                            $catalog_id = $catl_d['id'];
                            $pr_cnt = mysqli_fetch_assoc(db::query("select count(*) c from product where catalog_id = '$catalog_id' and arh = 0"))['c'];
                            $c_qn = intval(@$cat_sum[$catalog_id]['quantity']);
                            $c_total = intval(@$cat_sum[$catalog_id]['total']);
                        ?>
                        <div class="uc_ui">
                            <div class="uc_uil">
                                <div class="uc_ui_number"><?=$number?></div>
                                <div class="uc_uiln">
                                    <div class="uc_uinu">
                                        <div class="uc_ui_name"><?=pbr::lbl($catl_d['name_kz'], @$catl_d['branch_id'], $f_branch)?></div>
                                    </div>
                                </div>
                                <div class="uc_uin_other"><?=$pr_cnt?> тағам</div>
                                <div class="uc_uin_other"><b><?=$c_qn?></b> шт</div>
                                <div class="uc_uin_other fr_price"><?=$c_total?></div>
                                <div class="uc_uin_other"><?=($all_total ? round($c_total * 100 / $all_total) : 0)?>%</div>
                            </div>
                        </div>
                    <? endwhile ?>
                    <div class="uc_ui op_total">
                        <div class="uc_uil">
                            <div class="uc_ui_number"></div>
                            <div class="uc_uiln"><div class="uc_uinu"><div class="uc_ui_name"><b>Барлығы</b></div></div></div>
                            <div class="uc_uin_other"></div>
                            <div class="uc_uin_other"><b><?=$all_qn?></b> шт</div>
                            <div class="uc_uin_other fr_price"><b><?=$all_total?></b></div>
                            <div class="uc_uin_other">100%</div>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </div>
    
	<div class="">
        <div class="bl_c">
            <div class="uc_u">
        
                <div class="uc_uh">
                    <div class="uc_uhn">
                        <div class="uc_uh_number">#</div>
                        <div class="uc_uh_name">Тауар атауы</div>
                        <div class="uc_uh_other">Каталог</div>
                        <div class="uc_uh_other">Тауар бағасы</div>
                        <div class="uc_uh_other">Сатылым саны</div>
                        <div class="uc_uh_other">Жалпы суммасы</div>
                        <div class="uc_uh_other">Үлесі</div>
                    </div>
                </div>
                <div class="uc_uc">
                    <? while ($cashboxp_d = mysqli_fetch_assoc($cashboxp)): ?>
                        <? $product_d = product::product($cashboxp_d['product_id']) ?>
                        <? $catalog_d = product::pr_catalog($product_d['catalog_id']) ?>
                        <? if ($product_d): ?>
                            <? $number++; ?>
                            <div class="uc_ui">
                                <div class="uc_uil">
                                    <div class="uc_ui_number"><?=$number?></div>
                                    <a class="uc_uiln cpp_open" href="/products/item/?id=<?=$product_d['id']?>" data-id="<?=$product_d['id']?>" title="Құрамы мен себесін көру">
                                        <div class="uc_uinu">
                                            <div class="uc_ui_name"><?=pbr::lbl($product_d['name_kz'], @$product_d['branch_id'], $f_branch)?></div>
                                        </div>
                                    </a>
                                    <div class="uc_uin_other"><?=pbr::lbl(@$catalog_d['name_kz'], @$catalog_d['branch_id'], $f_branch)?></div>
                                    <div class="uc_uin_other fr_price"><?=$cashboxp_d['price']?></div>
                                    <div class="uc_uin_other "><?=$cashboxp_d['quantity']?> шт</div>
                                    <div class="uc_uin_other fr_price"><?=$cashboxp_d['total']?></div>
                                    <div class="uc_uin_other"><?=($all_total ? round($cashboxp_d['total'] * 100 / $all_total, 1) : 0)?>%</div>
                                </div>
                            </div>
                        <? endif ?>
                    <? endwhile ?>

                </div>
            </div>
        </div>
    </div>

<? include "../block/footer.php"; ?>

	<? include "../products/comp_pop.php"; // тағам атауын басса, құрамы попап болып ашылады (бет ауыспайды) ?>
