<?php

/** Run inside legacy Uniflow. Only anonymous catalog structure, no arbitrary column export. */
declare(strict_types=1);
use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;

require getcwd() . '/vendor/autoload.php';
(new Dotenv())->bootEnv(getcwd() . '/.env');
$k = new Kernel('prod', false);
$k->boot();
$db = $k->getContainer()->get('doctrine')->getConnection();
$db->executeStatement('BEGIN ISOLATION LEVEL REPEATABLE READ READ ONLY');
foreach (['sylius_order', 'sylius_payment'] as $t) {
    if ($db->fetchOne("SELECT count(*) FROM {$t}")) {
        throw new RuntimeException('Review live orders first');
    }
}
$rich = getenv('REVIEWED_CATALOG_COPY') === '1';
if ($rich && !str_ends_with($db->fetchOne('SELECT current_database()'), '_demo')) {
    throw new RuntimeException('Anonymized local restore required');
}
$out = ['tables' => [], 'links' => [], 'counts' => []];
foreach ($db->fetchFirstColumn("select tablename from pg_tables where schemaname='public' order by 1") as $t) {
    if (!preg_match('/^sylius_(product|channel|catalog_promotion|promotion|tax|zone|shipping|locale|currency|country|province|customer_group)[a-z_]*$/D', $t)) {
        continue;
    }
    $fields = $db->fetchFirstColumn("select column_name from information_schema.columns where table_schema='public' and table_name=?", [$t]);
    $cols = array_values(array_filter($fields, static fn ($c) => preg_match('/^(id|[a-z_]+_id|tree_root|belongs_to|position|enabled|price|minimum_price|original_price)$/D', $c)));
    if ($rich && preg_match('/^sylius_(product|tax|channel|currency|locale|catalog_promotion|promotion|zone|shipping)/D', $t) && !in_array($t, ['sylius_promotion_coupon', 'sylius_product_review'], true)) {
        $allowed = explode(' ', 'code name description short_description slug locale locale_code type path date_value datetime_value text_value integer_value boolean_value json_value float_value configuration starts_at ends_at priority exclusive calculator amount included_in_price start_date end_date usage_limit coupon_based tracked shipping_required');
        $cols = array_unique(array_merge($cols, array_intersect($fields, $allowed)));
    }
    if (!$cols) {
        throw new RuntimeException($t);
    }
    $out['counts'][$t] = (int) $db->fetchOne("SELECT count(*) FROM {$t}");
    $rows = $db->fetchAllAssociative('SELECT ' . implode(',', $cols) . " FROM {$t}");
    if ($t === 'sylius_channel_pricing') {
        $rows = $db->fetchAllAssociative('SELECT p.id,p.price,p.product_variant_id,c.id channel_id FROM sylius_channel_pricing p JOIN sylius_channel c ON c.code=p.channel_code');
    }
    $out['tables'][$t] = $rows;
}
$out['tables']['sylius_shop_billing_data'] = $db->fetchAllAssociative('SELECT id FROM sylius_shop_billing_data');
$out['counts']['sylius_shop_billing_data'] = count($out['tables']['sylius_shop_billing_data']);
foreach ($db->fetchAllAssociative("select conrelid::regclass::text as t,pg_get_constraintdef(oid) as def from pg_constraint where contype='f' and connamespace='public'::regnamespace") as $fk) {
    if (!isset($out['tables'][$fk['t']])) {
        continue;
    }
    if (!preg_match('/FOREIGN KEY \((\w+)\) REFERENCES (\w+)\(id\)/', $fk['def'], $m)) {
        throw new RuntimeException('Unexpected FK');
    }
    $out['links'][] = [$fk['t'], $m[1], $m[2]];
}
$out['links'][] = ['sylius_channel_pricing', 'channel_id', 'sylius_channel'];
$out['currencies'] = $db->fetchAllKeyValue('SELECT id,code FROM sylius_currency');
$out['customers'] = (int) $db->fetchOne('SELECT count(*) FROM sylius_customer');
$db->executeStatement('ROLLBACK');
echo json_encode($out, JSON_THROW_ON_ERROR);
