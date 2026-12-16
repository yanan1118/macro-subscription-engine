<?php
/**
 * Template Name: AI Capital Cycle Monitor
 * Description: SAS Minerva - AI Capital Cycle research data (trilingual, verification-aware, v2.4 alert framework)
 */

if (!defined('ABSPATH')) {
    exit;
}

/* ============================================================
 * 1. 语言识别：优先 ?lang=，其次主题全局语言，默认 en
 * ============================================================ */
$aic_allowed = array('zh', 'en', 'fr');
$aic_lang = '';
if (isset($_GET['lang']) && in_array(sanitize_key(wp_unslash($_GET['lang'])), $aic_allowed, true)) {
    $aic_lang = sanitize_key(wp_unslash($_GET['lang']));
} elseif (function_exists('minerva_get_current_language')) {
    $aic_lang = minerva_get_current_language();
}
if (!in_array($aic_lang, $aic_allowed, true)) {
    $aic_lang = 'en';
}

/* ============================================================
 * 2. 多语言字典（zh / en / fr）
 * ============================================================ */
$S = array(
    'title' => array('zh' => 'AI 资本周期监测', 'en' => 'AI Capital Cycle Monitor', 'fr' => "Suivi du cycle de capital de l'IA"),
    'badge' => array('zh' => 'SAS Minerva 研究框架', 'en' => 'SAS Minerva Research Framework', 'fr' => 'Cadre de recherche SAS Minerva'),
    'updated' => array('zh' => '数据文件更新', 'en' => 'Data file updated', 'fr' => 'Fichier de données mis à jour'),

    // 阶段与预警
    'phase_title' => array('zh' => '资本周期阶段与预警等级', 'en' => 'Capital Cycle Phase & Alert Level', 'fr' => "Phase du cycle et niveau d'alerte"),
    'phase' => array('zh' => '资本周期阶段', 'en' => 'Capital cycle phase', 'fr' => 'Phase du cycle'),
    'alert_level' => array('zh' => '预警等级', 'en' => 'Alert level', 'fr' => "Niveau d'alerte"),
    'phase_conf' => array('zh' => '阶段判断置信度（暂定，非统计概率）', 'en' => 'Phase confidence (provisional, not a probability)', 'fr' => 'Confiance de phase (provisoire, pas une probabilité)'),
    'state_conf' => array('zh' => 'T2 数据恶化状态置信度', 'en' => 'T2 data-state confidence', 'fr' => "Confiance dans l'état des données T2"),
    'level_word' => array('zh' => '等级', 'en' => 'Level', 'fr' => 'Niveau'),
    'level_none' => array('zh' => '未触发', 'en' => 'No alert', 'fr' => 'Aucune alerte'),
    'framework_title' => array('zh' => '预警框架说明', 'en' => 'How the alert framework works', 'fr' => "Fonctionnement du cadre d'alerte"),
    'recovery' => array('zh' => '恢复条件（须同时满足）', 'en' => 'Recovery (all required)', 'fr' => 'Redressement (toutes requises)'),
    'not_sufficient' => array('zh' => '不足以证明恢复', 'en' => 'Not sufficient on their own', 'fr' => 'Insuffisant à lui seul'),
    'rules_version' => array('zh' => '规则版本', 'en' => 'Rules version', 'fr' => 'Version des règles'),
    'prediction' => array('zh' => '可检验判断', 'en' => 'Testable call', 'fr' => 'Prévision vérifiable'),
    'check_by' => array('zh' => '检验日期', 'en' => 'Check by', 'fr' => 'À vérifier le'),

    // T2 摘要
    't2_summary_title' => array('zh' => 'T2 现金覆盖与外部融资', 'en' => 'T2 Cash Coverage & External Financing', 'fr' => 'T2 : couverture de trésorerie et financement externe'),
    'q_reported' => array('zh' => '季度聚合 T2b-1（报告口径）', 'en' => 'Quarterly aggregate T2b-1 (reported)', 'fr' => 'T2b-1 agrégé trimestriel (publié)'),
    'ttm_reported' => array('zh' => 'TTM 聚合 T2b-1（报告口径）', 'en' => 'TTM aggregate T2b-1 (reported)', 'fr' => 'T2b-1 agrégé TTM (publié)'),
    'ttm_normalized' => array('zh' => 'TTM 聚合 T2b-1（标准化口径）', 'en' => 'TTM aggregate T2b-1 (normalized)', 'fr' => 'T2b-1 agrégé TTM (normalisé)'),
    'ttm_cash' => array('zh' => 'TTM 聚合 T2b（现金口径，定级依据）', 'en' => 'TTM aggregate T2b (cash basis, used for grading)', 'fr' => 'T2b agrégé TTM (base trésorerie, sert au classement)'),
    't2b_yoy' => array('zh' => '季度同比变动', 'en' => 'Quarterly YoY change', 'fr' => 'Variation annuelle trimestrielle'),
    'risk_breadth' => array('zh' => '风险广度（低于 100% 的公司占 CapEx）', 'en' => 'Risk breadth (CapEx share below 100%)', 'fr' => 'Ampleur du risque (part du CapEx sous 100 %)'),
    'basis_note' => array(
        'zh' => '报告口径按公司披露计算；标准化口径剔除 Oracle 客户预付款和 Meta 未支付的法律计提；现金口径使用统一的现金资本开支，经过 2019–2026 年回测，用于定级。',
        'en' => 'Reported basis follows company disclosures; normalized basis removes Oracle customer prepayments and Meta unpaid legal accruals; cash basis uses uniform cash capex, is backtested on 2019-2026 and is used for grading.',
        'fr' => "La base publiée suit les déclarations des sociétés ; la base normalisée exclut les avances clients d'Oracle et les provisions juridiques non payées de Meta ; la base trésorerie utilise un CapEx en numéraire homogène, testé sur 2019-2026, et sert au classement.",
    ),
    't2a_label' => array('zh' => '外部融资依赖 T2a（TTM，含股权）', 'en' => 'External financing dependence T2a (TTM, incl. equity)', 'fr' => 'Dépendance au financement externe T2a (TTM, fonds propres inclus)'),
    't2a_line' => array('zh' => '观察线 40%（须连续两季）', 'en' => '40% observation line (2 consecutive quarters)', 'fr' => "Ligne d'observation 40 % (2 trimestres consécutifs)"),
    't2a_crossed' => array('zh' => '已越过观察线，起始于', 'en' => 'Line crossed since', 'fr' => 'Ligne franchie depuis'),
    't2a_quarters' => array('zh' => '连续季度数', 'en' => 'Consecutive quarters', 'fr' => 'Trimestres consécutifs'),
    't2a_debt_only' => array('zh' => '只算债务', 'en' => 'Debt only', 'fr' => 'Dette seule'),
    't2a_hist' => array('zh' => '2026 年前历史最高', 'en' => 'Highest before 2026', 'fr' => 'Plus haut avant 2026'),
    't2c_label' => array('zh' => '长期承债压力 T2c（承诺与债务 ÷ TTM OCF）', 'en' => 'Commitment & debt burden T2c (÷ TTM OCF)', 'fr' => "Charge d'engagements et de dette T2c (÷ OCF TTM)"),
    'net_role' => array('zh' => '角色', 'en' => 'Role', 'fr' => 'Rôle'),
    'net_role_v' => array('zh' => '辅助指标', 'en' => 'Auxiliary indicator', 'fr' => 'Indicateur auxiliaire'),
    'net_use' => array('zh' => '用途', 'en' => 'Purpose', 'fr' => 'Usage'),
    'net_use_v' => array('zh' => '融资依赖趋势', 'en' => 'Financing-dependence trend', 'fr' => 'Tendance de dépendance au financement'),
    'net_trig' => array('zh' => '风险触发', 'en' => 'Risk trigger', 'fr' => 'Déclenchement'),
    'net_trig_v' => array('zh' => '不单独触发', 'en' => 'No standalone trigger', 'fr' => 'Aucun déclenchement autonome'),
    'net_freq' => array('zh' => '更新频率', 'en' => 'Update frequency', 'fr' => 'Fréquence'),
    'net_freq_v' => array('zh' => '季度', 'en' => 'Quarterly', 'fr' => 'Trimestrielle'),
    'net_amounts' => array('zh' => '过去 12 个月（十亿美元）', 'en' => 'Past 12 months (USD bn)', 'fr' => 'Douze derniers mois (Md USD)'),
    'net_ext' => array('zh' => '外部融资', 'en' => 'External financing', 'fr' => 'Financement externe'),
    'net_cash' => array('zh' => '现金及短期投资变化', 'en' => 'Change in cash & short-term investments', 'fr' => 'Variation trésorerie et placements CT'),
    'net_abs' => array('zh' => '净消耗', 'en' => 'Absorbed', 'fr' => 'Absorbé'),
    'net_capex' => array('zh' => 'CapEx', 'en' => 'CapEx', 'fr' => 'CapEx'),
    'net_range' => array('zh' => '外部资金实际支付 capex（区间）', 'en' => 'Capex actually paid by external money (range)', 'fr' => 'CapEx effectivement payé par le financement externe (fourchette)'),
    'net_hist' => array('zh' => '历史', 'en' => 'History', 'fr' => 'Historique'),
    'net_q' => array('zh' => '季度', 'en' => 'Quarter', 'fr' => 'Trimestre'),
    'net_quad' => array('zh' => '与 T2b 联合解读', 'en' => 'Read together with T2b', 'fr' => 'Lecture conjointe avec T2b'),
    'net_quad_note' => array('zh' => '暂未设定高/低阈值', 'en' => 'High/low thresholds not yet set', 'fr' => 'Seuils haut/bas non encore fixés'),
    'hi' => array('zh' => '高', 'en' => 'High', 'fr' => 'Élevé'),
    'lo' => array('zh' => '低', 'en' => 'Low', 'fr' => 'Bas'),
    'net_strat' => array('zh' => '已识别并购与战略投资流出（TTM，十亿美元，不计入 capex）', 'en' => 'Identified acquisition & strategic-investment outflows (TTM, USD bn, outside capex)', 'fr' => 'Sorties identifiées acquisitions et investissements stratégiques (TTM, Md USD, hors CapEx)'),
    'capex_def' => array('zh' => 'CapEx 定义（核心口径）', 'en' => 'CapEx definition (core basis)', 'fr' => 'Définition du CapEx (base)'),
    'yoy_short' => array('zh' => '同比', 'en' => 'YoY', 'fr' => 'sur un an'),
    'net_liq' => array('zh' => '总流动性口径', 'en' => 'Total-liquidity basis', 'fr' => 'Base liquidité totale'),
    'funding_gap' => array('zh' => '过去 12 个月：外部融资 vs 现金缺口', 'en' => 'Past 12 months: external financing vs cash gap', 'fr' => 'Douze derniers mois : financement externe vs besoin de trésorerie'),
    'ext_fin' => array('zh' => '外部融资', 'en' => 'External financing', 'fr' => 'Financement externe'),
    'ocf_minus_capex' => array('zh' => '经营现金流 − 现金 CapEx', 'en' => 'OCF − cash CapEx', 'fr' => 'OCF − CapEx en numéraire'),

    // 信用、融资、商业化
    'credit_title' => array('zh' => '信用、融资结构与商业化证据', 'en' => 'Credit, Financing Structure & Monetization', 'fr' => 'Crédit, structure de financement et monétisation'),
    'credit_signals' => array('zh' => '信用信号', 'en' => 'Credit signals', 'fr' => 'Signaux de crédit'),
    'borrower_specific' => array('zh' => '个体借款方压力', 'en' => 'Borrower-specific stress', 'fr' => "Tension propre à l'emprunteur"),
    'systemic' => array('zh' => '系统性压力', 'en' => 'Systemic stress', 'fr' => 'Tension systémique'),
    'ai_financing' => array('zh' => 'AI 融资结构', 'en' => 'AI financing structure', 'fr' => 'Structure de financement IA'),
    'monetization' => array('zh' => '商业化证据', 'en' => 'Monetization evidence', 'fr' => 'Preuves de monétisation'),
    'prepay' => array('zh' => '客户预付', 'en' => 'Customer prepayments', 'fr' => 'Avances clients'),
    'cust_hw' => array('zh' => '客户自带硬件', 'en' => 'Customer-provided hardware', 'fr' => 'Matériel fourni par les clients'),
    'vendor_fin' => array('zh' => '供应商融资', 'en' => 'Vendor financing', 'fr' => 'Financement fournisseurs'),

    'method' => array(
        'zh' => '本页数值对照公司财报或 SEC 文件核验；标 Derived 的为推算值，标 Reported 的为媒体或二手来源、尚待核实。',
        'en' => 'Figures are checked against company filings or SEC documents; Derived marks computed values, Reported marks media or secondary sources not yet confirmed.',
        'fr' => "Les chiffres sont vérifiés par rapport aux documents des sociétés ou de la SEC ; Derived indique une valeur calculée, Reported une source de presse ou secondaire non encore confirmée.",
    ),
    'admin_preview' => array('zh' => '管理员预览：显示待核验数值和草稿日志（公众看不到）', 'en' => 'Admin preview: pending values and draft log entries are shown (not visible to the public)', 'fr' => 'Aperçu administrateur : valeurs en attente et entrées brouillon affichées (non visibles du public)'),
    'st_verified' => array('zh' => '已核验', 'en' => 'Verified', 'fr' => 'Vérifié'),
    'st_pending' => array('zh' => '待核验', 'en' => 'Pending verification', 'fr' => 'En cours de vérification'),
    'st_derived' => array('zh' => '推算', 'en' => 'Derived', 'fr' => 'Calculé'),
    'st_estimate' => array('zh' => '估算', 'en' => 'Estimate', 'fr' => 'Estimation'),
    'st_partial' => array('zh' => '部分', 'en' => 'Partial', 'fr' => 'Partiel'),
    'st_reported' => array('zh' => '已报道，待核实', 'en' => 'Reported, unconfirmed', 'fr' => 'Rapporté, non confirmé'),
    'st_draft' => array('zh' => '草稿（仅管理员可见）', 'en' => 'Draft (admin only)', 'fr' => 'Brouillon (administrateur uniquement)'),

    'section_table' => array('zh' => '核心云厂商财务与 T2 指标（买方）', 'en' => 'Core Hyperscalers: Financials & T2 Metrics (Buy Side)', 'fr' => 'Hyperscalers : données financières et métriques T2 (acheteurs)'),
    'supplier_section_title' => array('zh' => 'AI 硬件供应链（供给方）', 'en' => 'AI Hardware Supply Chain (Supply Side)', 'fr' => "Chaîne d'approvisionnement matérielle IA (fournisseurs)"),
    'c_company' => array('zh' => '公司 / 实体', 'en' => 'Company / Entity', 'fr' => 'Société / Entité'),
    'c_period' => array('zh' => '报告期', 'en' => 'Period', 'fr' => 'Période'),
    'c_status' => array('zh' => '状态', 'en' => 'Status', 'fr' => 'Statut'),
    'c_capex' => array('zh' => '资本开支（含租赁）', 'en' => 'CapEx (incl. leases)', 'fr' => 'CapEx (avec baux)'),
    'c_ratio' => array('zh' => 'T2b 现金覆盖', 'en' => 'T2b coverage', 'fr' => 'Couverture T2b'),
    'c_ocf' => array('zh' => '经营现金流', 'en' => 'Operating cash flow', 'fr' => 'Flux opérationnel'),
    'c_fcf' => array('zh' => '自由现金流', 'en' => 'Free cash flow', 'fr' => 'Flux disponible'),
    'c_debt' => array('zh' => '债务', 'en' => 'Debt', 'fr' => 'Dette'),
    'c_leases' => array('zh' => '租赁（融资 / 未启动）', 'en' => 'Leases (finance / uncommenced)', 'fr' => 'Baux (financement / non commencés)'),
    'c_source' => array('zh' => '口径与来源', 'en' => 'Definition & source', 'fr' => 'Définition et source'),
    'not_in_agg' => array('zh' => '未计入本期聚合（期间不对齐）', 'en' => 'Not in current aggregate (period not aligned)', 'fr' => "Hors agrégat actuel (période non alignée)"),
    'sup_capex' => array('zh' => '资本开支 / 供给承诺', 'en' => 'CapEx / supply commitments', 'fr' => "CapEx / engagements d'approvisionnement"),
    'sup_guarantee' => array('zh' => '担保上限', 'en' => 'Guarantee cap', 'fr' => 'Plafond de garantie'),
    'sup_ai_rev' => array('zh' => 'AI 营收 / 数据中心营收', 'en' => 'AI / data-center revenue', 'fr' => 'Revenus IA / data center'),
    'lbl_capex_cash' => array('zh' => '现金资本开支', 'en' => 'Cash CapEx', 'fr' => 'CapEx en numéraire'),
    'lbl_sup_role' => array('zh' => 'AI 基础设施供应商', 'en' => 'AI infrastructure supplier', 'fr' => "Fournisseur d'infrastructure IA"),
    'lbl_sup_cap' => array('zh' => '供给与产能承诺', 'en' => 'Supply & capacity commitments', 'fr' => 'Engagements de capacité'),
    'lbl_dc' => array('zh' => '数据中心营收', 'en' => 'Data-center revenue', 'fr' => 'Revenus data center'),
    'lease_fin' => array('zh' => '融资租赁负债', 'en' => 'Finance lease liab.', 'fr' => 'Passif location-financement'),
    'lease_uncommenced' => array('zh' => '未启动租赁', 'en' => 'Uncommenced leases', 'fr' => 'Baux non commencés'),
    'period_end' => array('zh' => '截止', 'en' => 'End', 'fr' => 'Clôture'),
    'source_link' => array('zh' => '来源', 'en' => 'Source', 'fr' => 'Source'),

    'log_title' => array('zh' => '研究日志与失效条件', 'en' => 'Research log & invalidation triggers', 'fr' => "Journal de recherche et conditions d'invalidation"),
    'log_empty' => array('zh' => '尚无已发布的研究记录。', 'en' => 'No published research entries yet.', 'fr' => 'Aucune entrée publiée pour le moment.'),
    'l_date' => array('zh' => '日期', 'en' => 'Date', 'fr' => 'Date'),
    'l_hypothesis' => array('zh' => '待检验的假设', 'en' => 'Hypothesis under test', 'fr' => 'Hypothèse testée'),
    'l_evidence' => array('zh' => '支持证据', 'en' => 'Supporting evidence', 'fr' => "Éléments à l'appui"),
    'l_conflict' => array('zh' => '冲突信号', 'en' => 'Conflicting signals', 'fr' => 'Signaux contradictoires'),
    'l_invalid' => array('zh' => '升级与失效条件', 'en' => 'Escalation & invalidation triggers', 'fr' => "Conditions d'escalade et d'invalidation"),
    'l_revision' => array('zh' => '修订原因', 'en' => 'Reason for revision', 'fr' => 'Motif de la révision'),
    'l_addenda' => array('zh' => '补充记录', 'en' => 'Addenda', 'fr' => 'Compléments'),
    'unavailable' => array('zh' => '数据暂时无法加载。', 'en' => 'Data temporarily unavailable.', 'fr' => 'Données temporairement indisponibles.'),
    'no_companies' => array('zh' => '暂无公司数据。', 'en' => 'No company data yet.', 'fr' => "Aucune donnée de société pour l'instant."),
    'disclaimer' => array(
        'zh' => '法律声明与免责：本页内容仅供一般性研究参考，不构成投资建议。SAS Minerva 提供分析框架。',
        'en' => 'Legal notice & disclaimer: For general research purposes only; not investment advice. SAS Minerva provides analytical frameworks.',
        'fr' => "Mentions légales : à des fins de recherche générale uniquement ; ne constitue pas un conseil en investissement. SAS Minerva fournit des cadres d'analyse.",
    ),
);

/* ============================================================
 * 3. 辅助函数
 * ============================================================ */
$t = function ($key) use ($S, $aic_lang) {
    if (!isset($S[$key])) { return $key; }
    return isset($S[$key][$aic_lang]) ? $S[$key][$aic_lang] : $S[$key]['en'];
};

$loc = function ($v) use ($aic_lang) {
    if (is_array($v)) {
        if (isset($v[$aic_lang])) { return (string) $v[$aic_lang]; }
        if (isset($v['en'])) { return (string) $v['en']; }
        return '';
    }
    return is_scalar($v) ? (string) $v : '';
};

// 按路径取值：$get($arr, 'a.b.c')
$get = function ($arr, $path, $default = null) {
    $cur = $arr;
    foreach (explode('.', $path) as $k) {
        if (!is_array($cur) || !array_key_exists($k, $cur)) { return $default; }
        $cur = $cur[$k];
    }
    return $cur === null ? $default : $cur;
};

$as_list = function ($v) {
    if ($v === null || $v === '') { return array(); }
    if (is_array($v) && (isset($v['zh']) || isset($v['en']) || isset($v['fr']))) { return array($v); }
    return is_array($v) ? array_values($v) : array($v);
};

$can_preview = current_user_can('manage_options');

$status_label = function ($raw) use ($t) {
    $map = array('verified' => 'st_verified', 'pending' => 'st_pending', 'derived' => 'st_derived',
                 'estimate' => 'st_estimate', 'partial' => 'st_partial', 'reported' => 'st_reported');
    $k = strtolower((string) $raw);
    return isset($map[$k]) ? $t($map[$k]) : (string) $raw;
};

$fmt_date = function ($ts) use ($aic_lang) {
    $months = array(
        'en' => array('', 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'),
        'fr' => array('', 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'),
    );
    $y = (int) wp_date('Y', $ts); $m = (int) wp_date('n', $ts); $d = (int) wp_date('j', $ts);
    if ($aic_lang === 'zh') { return $y . '年' . $m . '月' . $d . '日'; }
    if ($aic_lang === 'fr') { return $d . ' ' . $months['fr'][$m] . ' ' . $y; }
    return $months['en'][$m] . ' ' . $d . ', ' . $y;
};

$num = function ($val, $dec = 2) {
    if ($val === null || $val === '' || !is_numeric($val)) { return '—'; }
    $sign = $val < 0 ? '−' : '';
    return $sign . number_format_i18n(abs((float) $val), $dec);
};

$pct = function ($val, $dec = 1) use ($num) {
    if ($val === null || $val === '' || !is_numeric($val)) { return '—'; }
    return $num($val * 100, $dec) . '%';
};

$cell = function ($val, $dec = 1, $prefix = '', $suffix = '', $status = 'verified') use ($t, $can_preview) {
    if ($val === null || $val === '') {
        return '<span class="aic-na">—</span>';
    }
    if ($status === 'pending' && !$can_preview) {
        return '<span class="aic-na">—</span>';
    }
    $sign = is_numeric($val) && $val < 0 ? '−' : '';
    $html = $sign . esc_html($prefix . number_format_i18n(abs((float) $val), $dec) . $suffix);
    if ($status === 'pending' || $status === 'reported') {
        $html .= ' <span class="aic-flag">' . esc_html($t($status === 'pending' ? 'st_pending' : 'st_reported')) . '</span>';
    }
    return $html;
};

$render_items = function ($v) use ($loc, $as_list, $t) {
    $out = '';
    foreach ($as_list($v) as $it) {
        if (is_array($it) && isset($it['text'])) {
            $text = $loc($it['text']);
            if ($text === '') { continue; }
            $link = !empty($it['source_url']) ? ' <a href="' . esc_url($it['source_url'], array('http', 'https')) . '" target="_blank" rel="noopener noreferrer">' . esc_html($t('source_link')) . '</a>' : '';
            $out .= '<li>' . esc_html($text) . $link . '</li>';
        } else {
            $text = $loc($it);
            if ($text !== '') { $out .= '<li>' . esc_html($text) . '</li>'; }
        }
    }
    return $out === '' ? '<span class="aic-na">—</span>' : '<ul class="aic-list">' . $out . '</ul>';
};

/* ============================================================
 * 4. 读取 JSON
 * ============================================================ */
$data_file = get_template_directory() . '/ai-capital-data.json';
$ai_data = array();
$load_error = '';
$file_time = '';

if (!file_exists($data_file)) {
    $load_error = 'file not found: ai-capital-data.json';
} else {
    $raw = file_get_contents($data_file);
    $raw = preg_replace('/^\xEF\xBB\xBF/', '', (string) $raw);
    $decoded = json_decode($raw, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
        $load_error = 'invalid JSON: ' . json_last_error_msg();
    } else {
        $ai_data = $decoded;
        $mtime = filemtime($data_file);
        if ($mtime) { $file_time = $fmt_date($mtime); }
    }
}

$regime = isset($ai_data['regime_summary']) && is_array($ai_data['regime_summary']) ? $ai_data['regime_summary'] : array();
$phase = isset($regime['phase_assessment']) && is_array($regime['phase_assessment']) ? $regime['phase_assessment'] : array();
$af = isset($regime['alert_framework']) && is_array($regime['alert_framework']) ? $regime['alert_framework'] : array();
$backtest = isset($af['backtest']) && is_array($af['backtest']) ? $af['backtest'] : array();
$data_version = isset($ai_data['data_version']) ? (string) $ai_data['data_version'] : '';

$all_companies = (isset($ai_data['companies']) && is_array($ai_data['companies'])) ? $ai_data['companies'] : array();
$buy_side_companies = array();
$supplier_companies = array();
foreach ($all_companies as $comp) {
    if (isset($comp['role']) && $comp['role'] === 'supplier') {
        $supplier_companies[] = $comp;
    } else {
        $buy_side_companies[] = $comp;
    }
}
$supplier_side_extra = (isset($ai_data['supplier_side']) && is_array($ai_data['supplier_side'])) ? $ai_data['supplier_side'] : array();
$credit = isset($ai_data['credit_signals']) && is_array($ai_data['credit_signals']) ? $ai_data['credit_signals'] : array();
$financing = isset($ai_data['ai_financing']) && is_array($ai_data['ai_financing']) ? $ai_data['ai_financing'] : array();
$monet = isset($ai_data['monetization_evidence']) && is_array($ai_data['monetization_evidence']) ? $ai_data['monetization_evidence'] : array();

// 研究日志：草稿只给管理员看；最新的放在最前
$logs_all = (isset($ai_data['research_log']) && is_array($ai_data['research_log'])) ? $ai_data['research_log'] : array();
$logs = array();
foreach ($logs_all as $lg) {
    if (!is_array($lg)) { continue; }
    $is_draft = isset($lg['status']) && strtolower((string) $lg['status']) === 'draft';
    if ($is_draft && !$can_preview) { continue; }
    $lg['_draft'] = $is_draft;
    $logs[] = $lg;
}
$logs = array_reverse($logs);

// 可检验判断：取最新一条可见日志里的
$prediction = null;
foreach ($logs as $lg) {
    if (!empty($lg['testable_prediction']) && is_array($lg['testable_prediction'])) {
        $prediction = $lg['testable_prediction'];
        $prediction['_draft'] = $lg['_draft'];
        break;
    }
}

// 现金口径 TTM（回测最新一季）
$cash_ttm = null;
$cash_ttm_q = '';
$bt_ttm = $get($backtest, 'aggregate_t2b_ttm', array());
if (is_array($bt_ttm) && !empty($bt_ttm)) {
    $keys = array_keys($bt_ttm);
    $cash_ttm_q = end($keys);
    $cash_ttm = $bt_ttm[$cash_ttm_q];
}

// 当前预警等级名称
$cur_level = isset($af['current_level']) ? (int) $af['current_level'] : null;
$level_name = '';
if (!empty($af['levels']) && is_array($af['levels'])) {
    foreach ($af['levels'] as $lv) {
        if (isset($lv['level']) && (int) $lv['level'] === $cur_level) {
            $level_name = isset($lv['name']) ? $loc($lv['name']) : '';
        }
    }
}

if (isset($_GET['lang']) && !headers_sent()) {
    nocache_headers();
}

get_header();
?>

<style>
  .aic-wrap { background: #f4f6f8; padding: 40px 20px; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; color: #24292e; }
  .aic-container { max-width: 1280px; margin: 0 auto; }
  .aic-card { background: #fff; border: 1px solid #e1e4e8; border-radius: 8px; padding: 24px; margin-bottom: 28px; box-shadow: 0 2px 4px rgba(0,0,0,.02); }
  .aic-card.top { border-top: 4px solid #0366d6; }
  .aic-card.phase { border-top: 4px solid #e36209; }
  .aic-head { display: flex; justify-content: space-between; align-items: flex-end; flex-wrap: wrap; gap: 12px; }
  .aic-head h1 { margin: 10px 0 0; font-size: 28px; font-weight: 700; color: #24292e; }
  .aic-tag { font-size: 11px; font-weight: 700; color: #0366d6; background: #f1f8ff; padding: 4px 8px; border-radius: 4px; text-transform: uppercase; letter-spacing: 1px; }
  .aic-muted { font-size: 12px; color: #6a737d; }
  .aic-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; margin: 18px 0; }
  .aic-stat { background: #fafbfc; border: 1px solid #e1e4e8; border-radius: 6px; padding: 12px 14px; }
  .aic-stat b { display: block; font-size: 22px; color: #0366d6; }
  .aic-stat b.warn { color: #e36209; }
  .aic-stat b.alert { color: #d73a49; }
  .aic-stat span { font-size: 12px; color: #586069; }
  .aic-stat.key { border-color: #0366d6; background: #f1f8ff; }
  .aic-method { font-size: 14px; line-height: 1.6; color: #24292e; margin: 0; }
  .aic-preview { margin-top: 12px; font-size: 12px; background: #fff8c5; border: 1px solid #e3d04f; border-radius: 6px; padding: 8px 12px; }
  h2.aic-h2 { margin: 0 0 16px; padding-bottom: 8px; border-bottom: 2px solid #2c3e50; color: #2c3e50; font-size: 18px; font-weight: 700; }
  h3.aic-h3 { font-size: 14px; font-weight: 700; color: #2c3e50; margin: 0 0 8px; }
  .aic-scroll { overflow-x: auto; }
  table.aic-table { width: 100%; border-collapse: collapse; font-size: 13px; text-align: left; min-width: 1100px; }
  table.aic-table.narrow { min-width: 0; }
  table.aic-table th { background: #fafbfc; color: #586069; padding: 10px 12px; border-bottom: 1px solid #e1e4e8; font-weight: 600; white-space: nowrap; }
  table.aic-table td { padding: 12px; border-bottom: 1px solid #eaecef; vertical-align: top; }
  .aic-co strong { display: block; }
  .aic-sub { font-size: 11px; color: #6a737d; display: block; margin-top: 2px; }
  .aic-badge { display: inline-block; font-size: 11px; font-weight: 600; padding: 2px 8px; border-radius: 10px; white-space: nowrap; background: #eef1f4; color: #586069; }
  .aic-badge.verified { background: #dcffe4; color: #1a7f37; }
  .aic-badge.pending, .aic-badge.reported, .aic-badge.draft { background: #fff5b1; color: #735c0f; }
  .aic-flag { font-size: 10px; background: #fff5b1; color: #735c0f; padding: 1px 5px; border-radius: 3px; }
  .aic-na { color: #a0a7b0; }
  .aic-note { font-size: 12px; color: #6a737d; margin: 12px 0 0; line-height: 1.5; }
  .aic-log { border-left: 4px solid #0366d6; background: #fafbfc; border-radius: 0 6px 6px 0; padding: 16px; margin-bottom: 16px; border: 1px solid #e1e4e8; border-left-width: 4px; }
  .aic-log.draft { border-left-color: #e3d04f; }
  .aic-log h3 { margin: 0 0 8px; font-size: 16px; }
  .aic-log h4 { margin: 12px 0 4px; font-size: 12px; text-transform: uppercase; letter-spacing: .5px; color: #586069; }
  .aic-log p { margin: 0; font-size: 14px; line-height: 1.6; }
  .aic-list { margin: 0; padding-left: 18px; font-size: 14px; line-height: 1.6; }
  .aic-notice { background: #fff; border: 1px solid #e1e4e8; border-radius: 8px; padding: 30px; text-align: center; color: #586069; }
  .aic-legal { margin-top: 20px; padding-top: 14px; border-top: 1px solid #eaecef; font-size: 11px; color: #6a737d; line-height: 1.5; }
  .aic-grid-2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 16px; margin-top: 12px; }
  .aic-mini-box { background: #fafbfc; border: 1px solid #e1e4e8; border-radius: 6px; padding: 12px; font-size: 13px; line-height: 1.6; }
  .aic-flagline { margin: 4px 0 0; font-size: 14px; line-height: 1.6; }
  details.aic-details { margin-top: 14px; font-size: 13px; }
  details.aic-details summary { cursor: pointer; font-weight: 600; color: #0366d6; }
  .aic-levels { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 12px; margin-top: 10px; }
  .aic-level { border: 1px solid #e1e4e8; border-radius: 6px; padding: 10px 12px; background: #fafbfc; }
  .aic-level.current { border-color: #e36209; background: #fff8f2; }
  .aic-pred { margin-top: 14px; background: #f1f8ff; border: 1px solid #c8e1ff; border-radius: 6px; padding: 10px 12px; font-size: 13px; line-height: 1.6; }
</style>

<main id="primary" class="site-main aic-wrap">
  <div class="aic-container">

    <?php if ($load_error !== '') : ?>
      <div class="aic-notice">
        <?php echo esc_html($t('unavailable')); ?>
        <?php if ($can_preview) : ?>
          <div class="aic-muted" style="margin-top:8px;"><?php echo esc_html($load_error); ?></div>
        <?php endif; ?>
      </div>
    <?php else : ?>

      <!-- 0. 标题 -->
      <div class="aic-card top">
        <div class="aic-head">
          <div>
            <span class="aic-tag"><?php echo esc_html($t('badge') . ($data_version !== '' ? ' (v' . $data_version . ')' : '')); ?></span>
            <h1><?php echo esc_html($t('title')); ?></h1>
          </div>
          <?php if ($file_time !== '') : ?>
            <div class="aic-muted"><?php echo esc_html($t('updated')); ?>: <?php echo esc_html($file_time); ?></div>
          <?php endif; ?>
        </div>
        <p class="aic-method" style="margin-top:15px;"><?php echo esc_html($t('method')); ?></p>
        <?php if ($can_preview) : ?>
          <div class="aic-preview"><?php echo esc_html($t('admin_preview')); ?></div>
        <?php endif; ?>
      </div>

      <!-- 1. 阶段与预警 -->
      <?php if (!empty($phase) || !empty($af)) : ?>
      <div class="aic-card phase">
        <h2 class="aic-h2"><?php echo esc_html($t('phase_title')); ?></h2>
        <div class="aic-stats">
          <div class="aic-stat">
            <b class="warn" style="font-size:18px;"><?php echo esc_html(isset($phase['phase_label']) ? $loc($phase['phase_label']) : (isset($phase['phase']) ? $phase['phase'] : '—')); ?></b>
            <span><?php echo esc_html($t('phase')); ?></span>
          </div>
          <div class="aic-stat">
            <b class="warn" style="font-size:18px;">
              <?php
              if ($cur_level === null) { echo '—'; }
              elseif ($cur_level === 0) { echo esc_html($t('level_none')); }
              else { echo esc_html($t('level_word') . ' ' . $cur_level . ($level_name !== '' ? ' · ' . $level_name : '')); }
              ?>
            </b>
            <span><?php echo esc_html($t('alert_level')); ?></span>
          </div>
          <div class="aic-stat">
            <b style="font-size:18px;"><?php echo esc_html($get($regime, 'confidence_scope.phase_confidence.value', isset($phase['confidence']) ? $phase['confidence'] : '—')); ?></b>
            <span><?php echo esc_html($t('phase_conf')); ?></span>
          </div>
          <div class="aic-stat">
            <b style="font-size:18px;"><?php echo esc_html($get($regime, 'confidence_scope.t2_state_confidence.value', isset($regime['confidence_score']) ? $regime['confidence_score'] : '—')); ?></b>
            <span><?php echo esc_html($t('state_conf')); ?></span>
          </div>
        </div>
        <?php if (!empty($phase['flag'])) : ?>
          <p class="aic-flagline"><strong><?php echo esc_html($loc($phase['flag'])); ?></strong></p>
        <?php endif; ?>
        <?php if (!empty($af['current_level_note'])) : ?>
          <p class="aic-note"><?php echo esc_html($loc($af['current_level_note'])); ?></p>
        <?php endif; ?>

        <?php if (!empty($prediction)) : ?>
          <div class="aic-pred">
            <strong><?php echo esc_html($t('prediction')); ?>:</strong>
            <?php echo esc_html($loc(isset($prediction['claim']) ? $prediction['claim'] : '')); ?>
            <?php if (!empty($prediction['check_by'])) : ?>
              · <?php echo esc_html($t('check_by')); ?> <?php echo esc_html($prediction['check_by']); ?>
            <?php endif; ?>
            <?php if (!empty($prediction['_draft'])) : ?> <span class="aic-flag"><?php echo esc_html($t('st_draft')); ?></span><?php endif; ?>
          </div>
        <?php endif; ?>

        <?php if (!empty($af['levels']) && is_array($af['levels'])) : ?>
          <details class="aic-details">
            <summary><?php echo esc_html($t('framework_title')); ?><?php if (!empty($af['rules_version'])) : ?> · <?php echo esc_html($t('rules_version') . ' ' . $af['rules_version']); ?><?php endif; ?></summary>
            <div class="aic-levels">
              <?php foreach ($af['levels'] as $lv) : if (!is_array($lv)) { continue; } $is_cur = isset($lv['level']) && (int) $lv['level'] === $cur_level; ?>
                <div class="aic-level<?php echo $is_cur ? ' current' : ''; ?>">
                  <strong><?php echo esc_html($t('level_word') . ' ' . (isset($lv['level']) ? $lv['level'] : '') . ' · ' . (isset($lv['name']) ? $loc($lv['name']) : '')); ?></strong>
                  <?php if (!empty($lv['meaning'])) : ?><div class="aic-sub"><?php echo esc_html($loc($lv['meaning'])); ?></div><?php endif; ?>
                  <?php
                  $conds = array();
                  if (!empty($lv['conditions']) && is_array($lv['conditions'])) { $conds = $lv['conditions']; }
                  if (!empty($lv['chains']) && is_array($lv['chains'])) { $conds = array_values($lv['chains']); }
                  echo $render_items($conds);
                  ?>
                </div>
              <?php endforeach; ?>
              <?php $cd = $get($af, 'capex_definition.rules', array()); if (is_array($cd) && !empty($cd)) : ?>
                <div class="aic-level">
                  <strong><?php echo esc_html($t('capex_def')); ?></strong>
                  <?php if (!empty($af['rules_version_note'])) : ?><div class="aic-sub"><?php echo esc_html($loc($af['rules_version_note'])); ?></div><?php endif; ?>
                  <ol style="margin:6px 0 0 18px; padding:0; font-size:12px; color:#444;">
                    <?php foreach ($cd as $r) : if (!is_array($r)) { continue; } ?>
                      <li><?php echo esc_html(isset($r[$aic_lang]) ? $r[$aic_lang] : $get($r, 'en', '')); ?></li>
                    <?php endforeach; ?>
                  </ol>
                </div>
              <?php endif; ?>
              <?php if (!empty($af['recovery']['conditions'])) : ?>
                <div class="aic-level">
                  <strong><?php echo esc_html($t('recovery')); ?></strong>
                  <?php echo $render_items($af['recovery']['conditions']); ?>
                  <?php if (!empty($af['recovery']['not_sufficient'])) : ?>
                    <div class="aic-sub" style="margin-top:6px;"><?php echo esc_html($t('not_sufficient')); ?>: <?php echo esc_html(implode('; ', array_map($loc, (array) $af['recovery']['not_sufficient']))); ?></div>
                  <?php endif; ?>
                </div>
              <?php endif; ?>
            </div>
          </details>
        <?php endif; ?>
      </div>
      <?php endif; ?>

      <!-- 2. T2 现金覆盖与外部融资 -->
      <?php if (!empty($regime)) :
        $t2b1 = isset($regime['t2b_1']) ? $regime['t2b_1'] : array();
        $q_rep = $get($t2b1, 'value', isset($regime['aggregate_t2b']) ? $regime['aggregate_t2b'] : null);
        $ttm_rep = $get($t2b1, 'ttm');
        $ttm_norm = $get($regime, 't2b_1_normalized.ttm.value');
        $yoy_pp = isset($regime['t2b_yoy_change_pp']) ? $regime['t2b_yoy_change_pp'] : null;
        $risk_count = $get($regime, 't2b_2.count', 0);
        $risk_share = $get($regime, 't2b_2.capex_share');
        $t2a_bt = $get($backtest, 't2a_ttm', array());
        $t2a_status = $get($af, 't2a_status', array());
      ?>
      <div class="aic-card">
        <h2 class="aic-h2"><?php echo esc_html($t('t2_summary_title')); ?></h2>
        <div class="aic-stats">
          <div class="aic-stat">
            <b class="<?php echo (is_numeric($q_rep) && $q_rep < 1) ? 'alert' : ''; ?>"><?php echo esc_html($num($q_rep)); ?>x</b>
            <span><?php echo esc_html($t('q_reported')); ?></span>
          </div>
          <div class="aic-stat">
            <b><?php echo esc_html($num($ttm_rep)); ?>x</b>
            <span><?php echo esc_html($t('ttm_reported')); ?></span>
          </div>
          <div class="aic-stat">
            <b class="<?php echo (is_numeric($ttm_norm) && $ttm_norm < 1) ? 'warn' : ''; ?>"><?php echo esc_html($num($ttm_norm)); ?>x</b>
            <span><?php echo esc_html($t('ttm_normalized')); ?></span>
          </div>
          <div class="aic-stat key">
            <b><?php echo esc_html($num($cash_ttm, 3)); ?>x</b>
            <span><?php echo esc_html($t('ttm_cash')); ?><?php echo $cash_ttm_q !== '' ? ' · ' . esc_html($cash_ttm_q) : ''; ?></span>
          </div>
          <div class="aic-stat">
            <b class="alert"><?php echo esc_html($num($yoy_pp, 1)); ?> pp</b>
            <span><?php echo esc_html($t('t2b_yoy')); ?></span>
          </div>
          <div class="aic-stat">
            <b><?php echo esc_html($pct($risk_share)); ?></b>
            <span><?php echo esc_html($t('risk_breadth')); ?> (<?php echo (int) $risk_count; ?>/5)</span>
          </div>
        </div>
        <p class="aic-note" style="margin-top:0;"><?php echo esc_html($t('basis_note')); ?></p>

        <div class="aic-grid-2">
          <div class="aic-mini-box">
            <strong><?php echo esc_html($t('t2a_label')); ?></strong>
            <div class="aic-sub"><?php echo esc_html($t('t2a_line')); ?></div>
            <div style="margin-top:6px;">
              <b style="font-size:20px; color:#d73a49;"><?php echo esc_html($pct($get($t2a_status, 'value', $get($t2a_bt, 'current.2026Q3')), 1)); ?></b>
              <?php if (!empty($t2a_status['crossed_since'])) : ?>
                · <?php echo esc_html($t('t2a_crossed') . ' ' . $t2a_status['crossed_since']); ?>
                · <?php echo esc_html($t('t2a_quarters')); ?>: <?php echo (int) $get($t2a_status, 'consecutive_quarters_at_or_above', 0); ?>
              <?php endif; ?>
            </div>
            <?php $cur = $get($t2a_bt, 'current', array()); if (is_array($cur) && !empty($cur)) : ?>
              <div class="aic-sub" style="margin-top:4px;">
                <?php
                $parts = array();
                foreach ($cur as $q => $v) {
                    if (strpos($q, 'debt_only') !== false) { $parts[] = $t('t2a_debt_only') . ' ' . $pct($v); }
                    else { $parts[] = $q . ': ' . $pct($v); }
                }
                echo esc_html(implode(' | ', $parts));
                ?>
              </div>
            <?php endif; ?>
            <?php $hm = $get($t2a_bt, 'history_max_before_2026', array()); if (!empty($hm)) : ?>
              <div class="aic-sub"><?php echo esc_html($t('t2a_hist') . ': ' . $get($hm, 'cal_q', '') . ' ' . $pct($get($hm, 't2a_ext_ttm'))); ?></div>
            <?php endif; ?>
            <?php $gap = $get($t2a_bt, 'ttm_2026Q3_bn', array()); if (!empty($gap)) : ?>
              <div style="margin-top:8px;">
                <strong style="font-size:12px;"><?php echo esc_html($t('funding_gap')); ?></strong><br>
                <?php echo esc_html($t('ext_fin') . ': $' . $num($get($gap, 'external_financing'), 1) . 'B · ' . $t('ocf_minus_capex') . ': $' . $num($get($gap, 'ocf_minus_capex'), 1) . 'B'); ?>
              </div>
            <?php endif; ?>
            <?php if (!empty($t2a_bt['reading'])) : ?>
              <div class="aic-sub" style="margin-top:4px;"><?php echo esc_html($loc($t2a_bt['reading'])); ?></div>
            <?php endif; ?>
          </div>

          <div class="aic-mini-box">
            <strong><?php echo esc_html($t('t2c_label')); ?></strong>
            <div style="margin-top:4px; color:#586069; font-size:12px;">
              <?php if (isset($regime['t2c']['values']) && is_array($regime['t2c']['values'])) {
                  $t2c_parts = array();
                  foreach ($regime['t2c']['values'] as $tk => $tv) {
                      $t2c_parts[] = $tk . ': ' . $num($tv, 1) . 'x';
                  }
                  echo esc_html(implode('  |  ', $t2c_parts));
              } ?><br>
              <span style="font-size:11px; color:#6a737d;"><?php echo esc_html(isset($regime['t2c']['note']) ? $loc($regime['t2c']['note']) : ''); ?></span>
            </div>
          </div>
        </div>

        <?php $net = $get($regime, 't2a_net', array()); if (is_array($net) && !empty($net)) :
            $nl = $get($net, 'latest', array()); $nr = $get($net, 'capex_ext_funded_range', array()); ?>
        <div class="aic-mini-box" style="margin-top:16px;">
          <strong><?php echo esc_html($loc($get($net, 'name', ''))); ?></strong>
          <span class="aic-sub"><?php echo esc_html($get($net, 'as_of_cal_q', '')); ?> · <?php echo esc_html($status_label($get($net, 'status', ''))); ?></span>
          <div style="display:flex; flex-wrap:wrap; gap:24px; align-items:flex-end; margin-top:8px;">
            <div><b style="font-size:32px; color:#e36209;"><?php echo esc_html($pct($get($nl, 'value'), 0)); ?></b></div>
            <div class="aic-sub" style="font-size:12px;">
              <?php echo esc_html($t('net_role') . ': ' . $t('net_role_v') . ' · ' . $t('net_use') . ': ' . $t('net_use_v')); ?><br>
              <?php echo esc_html($t('net_trig') . ': ' . $t('net_trig_v') . ' · ' . $t('net_freq') . ': ' . $t('net_freq_v')); ?>
            </div>
          </div>
          <div style="margin-top:8px; font-size:13px;">
            <strong style="font-size:12px;"><?php echo esc_html($t('net_amounts')); ?></strong><br>
            <?php echo esc_html($t('net_ext') . ' ' . $num($get($nl, 'ext_ttm_bn'), 1) . ' − ' . $t('net_cash') . ' ' . $num($get($nl, 'cash_change_ttm_bn'), 1) . ' → ' . $t('net_abs') . ' ' . $num($get($nl, 'financing_absorbed_bn'), 1) . ' ÷ ' . $t('net_capex') . ' ' . $num($get($nl, 'capex_ttm_bn'), 1)); ?>
          </div>
          <?php if (!empty($nr)) : ?>
            <div style="margin-top:6px; font-size:13px;">
              <strong><?php echo esc_html($t('net_range')); ?>:</strong>
              <?php echo esc_html($pct($get($nr, 'min'), 0) . ' – ' . $pct($get($nr, 'max'), 0)); ?>
              <span class="aic-sub"><?php echo esc_html($loc($get($nr, 'note', ''))); ?></span>
            </div>
          <?php endif; ?>
          <?php $liq = $get($net, 'liquidity_adjusted', array()); if (!empty($liq)) : ?>
            <div class="aic-sub" style="margin-top:4px;"><?php echo esc_html($t('net_liq') . ' ≈ ' . $pct($get($liq, 'value'), 0) . ' — ' . $loc($get($liq, 'note', ''))); ?></div>
          <?php endif; ?>
          <div class="aic-sub" style="margin-top:6px;"><?php echo esc_html($loc($get($net, 'definition', ''))); ?></div>
          <?php $so = $get($net, 'strategic_outflows', array()); $soh = $get($so, 'history', array()); if (is_array($soh) && !empty($soh)) : ?>
            <div style="margin-top:8px; font-size:13px;">
              <strong style="font-size:12px;"><?php echo esc_html($t('net_strat')); ?></strong><br>
              <?php
              $sp = array();
              foreach (array_slice($soh, -5) as $sh) { if (is_array($sh)) { $sp[] = $get($sh, 'cal_q', '') . ' ' . $num($get($sh, 'identified_total'), 1); } }
              echo esc_html(implode(' → ', $sp));
              ?>
              <?php if (!empty($so['reading'])) : ?><span class="aic-sub"><?php echo esc_html($loc($so['reading'])); ?></span><?php endif; ?>
            </div>
          <?php endif; ?>

          <?php $nh = $get($net, 'history', array()); if (is_array($nh) && !empty($nh)) : ?>
            <div style="overflow-x:auto; margin-top:10px;">
              <table class="aic-table narrow">
                <thead><tr>
                  <th><?php echo esc_html($t('net_q')); ?></th>
                  <th><?php echo esc_html($t('net_ext')); ?></th>
                  <th><?php echo esc_html($t('net_abs')); ?></th>
                  <th><?php echo esc_html($t('net_capex')); ?></th>
                  <th>T2a-Net</th>
                  <th><?php echo esc_html($t('net_range')); ?></th>
                  <th>T2b TTM</th>
                </tr></thead>
                <tbody>
                <?php foreach ($nh as $h) : if (!is_array($h)) { continue; }
                    $hv = $get($h, 'absorbed_to_capex'); $bw = is_numeric($hv) ? max(0, min(100, $hv * 250)) : 0; ?>
                  <tr>
                    <td><?php echo esc_html($get($h, 'cal_q', '')); ?></td>
                    <td><?php echo esc_html($num($get($h, 'ext_ttm'), 1)); ?></td>
                    <td><?php echo esc_html($num($get($h, 'financing_absorbed'), 1)); ?></td>
                    <td><?php echo esc_html($num($get($h, 'capex_ttm'), 1)); ?></td>
                    <td style="white-space:nowrap;"><span style="display:inline-block; width:<?php echo (int) round($bw * 0.8); ?>px; height:8px; background:#e36209; border-radius:2px; vertical-align:middle;"></span> <?php echo esc_html($pct($hv, 1)); ?></td>
                    <td><?php echo esc_html($pct($get($h, 'capex_ext_funded_share_min'), 1) . ' – ' . $pct($get($h, 'capex_ext_funded_share_max'), 1)); ?></td>
                    <td><?php echo esc_html($num($get($h, 't2b_ttm'), 3)); ?>x</td>
                  </tr>
                <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>

          <?php $qd = $get($net, 'quadrants', array()); if (is_array($qd) && !empty($qd)) : ?>
            <div style="margin-top:10px;">
              <strong style="font-size:12px;"><?php echo esc_html($t('net_quad')); ?></strong>
              <span class="aic-sub"><?php echo esc_html($t('net_quad_note')); ?></span>
              <table class="aic-table narrow" style="margin-top:4px;">
                <thead><tr><th>T2b</th><th>T2a-Net</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($qd as $qq) : if (!is_array($qq)) { continue; } ?>
                  <tr>
                    <td><?php echo esc_html($t($get($qq, 't2b') === 'high' ? 'hi' : 'lo')); ?></td>
                    <td><?php echo esc_html($t($get($qq, 't2a_net') === 'high' ? 'hi' : 'lo')); ?></td>
                    <td><?php echo esc_html(isset($qq[$aic_lang]) ? $qq[$aic_lang] : $get($qq, 'en', '')); ?></td>
                  </tr>
                <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
          <?php if (!empty($net['reading'])) : ?>
            <p class="aic-note" style="margin-top:8px;"><?php echo esc_html($loc($net['reading'])); ?></p>
          <?php endif; ?>
        </div>
        <?php endif; ?>
      </div>
      <?php endif; ?>

      <!-- 3. 买方表格 -->
      <div class="aic-card">
        <h2 class="aic-h2"><?php echo esc_html($t('section_table')); ?></h2>
        <?php if (empty($buy_side_companies)) : ?>
          <div class="aic-notice"><?php echo esc_html($t('no_companies')); ?></div>
        <?php else : ?>
          <div class="aic-scroll">
            <table class="aic-table">
              <thead>
                <tr>
                  <th><?php echo esc_html($t('c_company')); ?></th>
                  <th><?php echo esc_html($t('c_period')); ?></th>
                  <th><?php echo esc_html($t('c_status')); ?></th>
                  <th><?php echo esc_html($t('c_capex')); ?></th>
                  <th><?php echo esc_html($t('c_ratio')); ?></th>
                  <th><?php echo esc_html($t('c_ocf')); ?></th>
                  <th><?php echo esc_html($t('c_fcf')); ?></th>
                  <th><?php echo esc_html($t('c_debt')); ?></th>
                  <th><?php echo esc_html($t('c_leases')); ?></th>
                  <th><?php echo esc_html($t('c_source')); ?></th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($buy_side_companies as $comp) :
                  $ticker = isset($comp['ticker']) ? $comp['ticker'] : '';
                  $name = isset($comp['name']) ? $comp['name'] : '';
                  $group = isset($comp['group']) ? $loc($comp['group']) : '';
                  $metrics = (isset($comp['metrics']) && is_array($comp['metrics'])) ? $comp['metrics'] : array();
                  foreach ($metrics as $m) :
                    $status = isset($m['status']) ? $m['status'] : 'Verified';
                    $status_lower = strtolower($status);
                    $period = isset($m['calendar_period']) ? $m['calendar_period'] : (isset($m['fiscal_period']) ? $m['fiscal_period'] : 'N/A');
                    $end_date = isset($m['calendar_end_date']) ? $m['calendar_end_date'] : '';
                    $ext = isset($m['t2_extended']) ? $m['t2_extended'] : array();
                    $capex_val = isset($ext['capex_incl_fl']['value']) ? $ext['capex_incl_fl']['value'] : (isset($m['capex_value']) ? $m['capex_value'] : null);
                    $ocf_val = isset($m['operating_cash_flow']) ? $m['operating_cash_flow'] : null;
                    $fcf_val = isset($m['free_cash_flow']) ? $m['free_cash_flow'] : null;
                    $t2b_ratio = isset($m['t2b_ratio']) ? $m['t2b_ratio'] : null;
                    $ltd_val = null;
                    if (isset($ext['total_debt']['value'])) { $ltd_val = $ext['total_debt']['value']; }
                    elseif (isset($ext['long_term_debt']['value'])) { $ltd_val = $ext['long_term_debt']['value']; }
                    elseif (isset($m['debt_lease_commitments'])) { $ltd_val = $m['debt_lease_commitments']; }
                    $fl_val = isset($ext['finance_lease_liabilities']['value']) ? $ext['finance_lease_liabilities']['value'] : null;
                    $uncommenced = isset($m['uncommenced_leases']) ? $m['uncommenced_leases'] : null;
                ?>
                  <tr>
                    <td class="aic-co">
                      <strong><?php echo esc_html($name); ?> (<?php echo esc_html($ticker); ?>)</strong>
                      <span class="aic-sub"><?php echo esc_html($group); ?></span>
                    </td>
                    <td>
                      <?php echo esc_html($period); ?>
                      <?php if (!empty($end_date)) : ?>
                        <span class="aic-sub"><?php echo esc_html($t('period_end')); ?>: <?php echo esc_html($end_date); ?></span>
                      <?php endif; ?>
                      <?php if (!empty($m['aggregate_window_note'])) : ?>
                        <span class="aic-sub" style="color:#735c0f;"><?php echo esc_html($t('not_in_agg')); ?></span>
                      <?php endif; ?>
                    </td>
                    <td><span class="aic-badge <?php echo esc_attr($status_lower); ?>"><?php echo esc_html($status_label($status)); ?></span></td>
                    <td><?php echo $cell($capex_val, 1, '$', 'B', $status_lower); ?></td>
                    <td><?php echo $cell($t2b_ratio, 2, '', 'x', $status_lower); ?></td>
                    <td><?php echo $cell($ocf_val, 1, '$', 'B', $status_lower); ?></td>
                    <td><?php echo $cell($fcf_val, 1, '$', 'B', $status_lower); ?></td>
                    <td><?php echo $cell($ltd_val, 1, '$', 'B', $status_lower); ?></td>
                    <td>
                      <div><?php echo $cell($fl_val, 1, '$', 'B', $status_lower); ?> <span class="aic-sub"><?php echo esc_html($t('lease_fin')); ?></span></div>
                      <div><?php echo $cell($uncommenced, 1, '$', 'B', $status_lower); ?> <span class="aic-sub"><?php echo esc_html($t('lease_uncommenced')); ?></span></div>
                    </td>
                    <td style="font-size:12px; color:#586069; max-width:220px;">
                      <?php echo isset($m['capex_definition']) ? esc_html($loc($m['capex_definition'])) : '<span class="aic-na">—</span>'; ?>
                      <?php if (!empty($m['source'])) : ?>
                        <span class="aic-sub"><?php echo esc_html($t('source_link')); ?>: <?php echo esc_html($loc($m['source'])); ?></span>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>

      <!-- 4. 供给方 -->
      <?php if (!empty($supplier_companies) || !empty($supplier_side_extra)) : ?>
      <div class="aic-card">
        <h2 class="aic-h2"><?php echo esc_html($t('supplier_section_title')); ?></h2>
        <div class="aic-scroll">
          <table class="aic-table">
            <thead>
              <tr>
                <th><?php echo esc_html($t('c_company')); ?></th>
                <th><?php echo esc_html($t('c_period')); ?></th>
                <th><?php echo esc_html($t('sup_capex')); ?></th>
                <th><?php echo esc_html($t('sup_guarantee')); ?></th>
                <th><?php echo esc_html($t('sup_ai_rev')); ?></th>
                <th><?php echo esc_html($t('c_source')); ?></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($supplier_companies as $sup_comp) :
                  $ticker = isset($sup_comp['ticker']) ? $sup_comp['ticker'] : '';
                  $name = isset($sup_comp['name']) ? $sup_comp['name'] : '';
                  $metrics = isset($sup_comp['metrics']) && is_array($sup_comp['metrics']) ? $sup_comp['metrics'] : array();
                  foreach ($metrics as $m) :
                      $ext = isset($m['t2_extended']) ? $m['t2_extended'] : array();
                      $ai_rev = isset($ext['ai_semiconductor_revenue']['value']) ? $ext['ai_semiconductor_revenue']['value'] : null;
                      $ai_rev_note = isset($ext['ai_semiconductor_revenue']['note']) ? $loc($ext['ai_semiconductor_revenue']['note']) : '';
                      $period = isset($m['fiscal_period']) ? $m['fiscal_period'] : (isset($m['calendar_period']) ? $m['calendar_period'] : '');
              ?>
              <tr>
                <td class="aic-co">
                  <strong><?php echo esc_html($name); ?> (<?php echo esc_html($ticker); ?>)</strong>
                  <span class="aic-sub"><?php echo esc_html(isset($sup_comp['group']) ? $loc($sup_comp['group']) : ''); ?></span>
                </td>
                <td><?php echo esc_html($period); ?>
                  <?php if (!empty($m['calendar_end_date'])) : ?><span class="aic-sub"><?php echo esc_html($t('period_end') . ': ' . $m['calendar_end_date']); ?></span><?php endif; ?>
                </td>
                <td><?php echo $cell(isset($m['capex_value']) ? $m['capex_value'] : null, 2, '$', 'B'); ?> <span class="aic-sub"><?php echo esc_html($t('lbl_capex_cash')); ?></span></td>
                <td><span class="aic-na">—</span></td>
                <td>
                  <?php echo $cell($ai_rev, 1, '$', 'B'); ?>
                  <?php if ($ai_rev_note !== '') : ?><span class="aic-sub"><?php echo esc_html($ai_rev_note); ?></span><?php endif; ?>
                </td>
                <td style="font-size:12px; color:#586069;"><?php echo esc_html(isset($m['source']) ? $loc($m['source']) : ''); ?></td>
              </tr>
              <?php endforeach; endforeach; ?>

              <?php foreach ($supplier_side_extra as $sup_key => $sup_data) : if (!is_array($sup_data)) { continue; }
                  $commit_status = strtolower(isset($sup_data['supply_and_capacity_commitments_status']) ? $sup_data['supply_and_capacity_commitments_status'] : 'verified');
              ?>
              <tr>
                <td class="aic-co">
                  <strong><?php echo esc_html($sup_key); ?></strong>
                  <span class="aic-sub"><?php echo esc_html($t('lbl_sup_role')); ?></span>
                </td>
                <td><?php echo esc_html(isset($sup_data['period_label']) ? $loc($sup_data['period_label']) : '—'); ?></td>
                <td>
                  <?php echo $cell(isset($sup_data['supply_and_capacity_commitments']) ? $sup_data['supply_and_capacity_commitments'] : null, 0, '$', 'B', $commit_status); ?>
                  <span class="aic-sub"><?php echo esc_html($t('lbl_sup_cap')); ?></span>
                </td>
                <td><?php echo $cell(isset($sup_data['openai_lease_guarantee_cap']) ? $sup_data['openai_lease_guarantee_cap'] : null, 0, '$', 'B'); ?></td>
                <td>
                  <?php echo $cell(isset($sup_data['data_center_revenue']) ? $sup_data['data_center_revenue'] : null, 1, '$', 'B'); ?>
                  <span class="aic-sub"><?php echo esc_html($t('lbl_dc')); ?></span>
                </td>
                <td style="font-size:12px; color:#586069;"><?php echo esc_html(isset($sup_data['note']) ? $loc($sup_data['note']) : ''); ?></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
      <?php endif; ?>

      <!-- 5. 信用、融资结构、商业化 -->
      <?php if (!empty($credit) || !empty($financing) || !empty($monet)) : ?>
      <div class="aic-card">
        <h2 class="aic-h2"><?php echo esc_html($t('credit_title')); ?></h2>
        <div class="aic-grid-2">

          <?php if (!empty($credit)) : ?>
          <div class="aic-mini-box">
            <h3 class="aic-h3"><?php echo esc_html($t('credit_signals')); ?></h3>
            <?php if (!empty($credit['items']) && is_array($credit['items'])) : ?>
              <ul class="aic-list" style="font-size:13px;">
              <?php foreach ($credit['items'] as $it) : if (!is_array($it)) { continue; }
                  $val = '';
                  if (isset($it['value_bp']) && $it['value_bp'] !== null) { $val = $num($it['value_bp'], 2) . ' bp'; }
                  elseif (isset($it['value_pct']) && $it['value_pct'] !== null) { $val = $num($it['value_pct'], 2) . '%'; }
              ?>
                <li>
                  <strong><?php echo esc_html(isset($it['name']) ? $loc($it['name']) : ''); ?></strong>
                  <?php if ($val !== '') : ?>: <?php echo esc_html($val); ?><?php endif; ?>
                  <?php if (!empty($it['date'])) : ?> (<?php echo esc_html($it['date']); ?>)<?php endif; ?>
                  <?php if (!empty($it['status'])) : ?> <span class="aic-flag"><?php echo esc_html($status_label($it['status'])); ?></span><?php endif; ?>
                  <?php if (!empty($it['note'])) : ?><span class="aic-sub"><?php echo esc_html($loc($it['note'])); ?></span><?php endif; ?>
                </li>
              <?php endforeach; ?>
              </ul>
            <?php endif; ?>
            <?php if (!empty($credit['layers'])) : ?>
              <div style="margin-top:8px; font-size:12px;">
                <?php echo esc_html($t('borrower_specific')); ?>: <strong><?php echo esc_html($loc($get($credit, 'layers.borrower_specific.status', '—'))); ?></strong>
                (<?php echo esc_html(implode(', ', (array) $get($credit, 'layers.borrower_specific.firms', array()))); ?>)<br>
                <?php echo esc_html($t('systemic')); ?>: <strong><?php echo esc_html($loc($get($credit, 'layers.systemic.status', '—'))); ?></strong>
              </div>
            <?php endif; ?>
            <?php if (!empty($credit['reading'])) : ?><p class="aic-note"><?php echo esc_html($loc($credit['reading'])); ?></p><?php endif; ?>
          </div>
          <?php endif; ?>

          <?php if (!empty($financing['items']) && is_array($financing['items'])) : ?>
          <div class="aic-mini-box">
            <h3 class="aic-h3"><?php echo esc_html($t('ai_financing')); ?></h3>
            <?php foreach ($financing['items'] as $fi) : if (!is_array($fi)) { continue; } $cp = $get($fi, 'counterparty_funding_plan', array()); ?>
              <strong><?php echo esc_html(isset($fi['firm']) ? $fi['firm'] : ''); ?></strong>
              <?php if (!empty($cp)) : ?>
                <div style="font-size:12px;">
                  <?php echo esc_html($t('prepay') . ' $' . $num($get($cp, 'customer_prepayments'), 0) . 'B · ' . $t('cust_hw') . ' $' . $num($get($cp, 'customer_provided_hardware'), 0) . 'B · ' . $t('vendor_fin') . ' $' . $num($get($cp, 'vendor_financing'), 0) . 'B'); ?>
                </div>
              <?php endif; ?>
              <?php if (!empty($fi['reading'])) : ?><p class="aic-note"><?php echo esc_html($loc($fi['reading'])); ?></p><?php endif; ?>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>

          <?php if (!empty($monet['items']) && is_array($monet['items'])) : ?>
          <div class="aic-mini-box">
            <h3 class="aic-h3"><?php echo esc_html($t('monetization')); ?></h3>
            <ul class="aic-list" style="font-size:13px;">
              <?php foreach ($monet['items'] as $mi) : if (!is_array($mi)) { continue; } ?>
                <li>
                  <strong><?php echo esc_html((isset($mi['firm']) ? $mi['firm'] : '') . ' · ' . (isset($mi['metric']) ? $loc($mi['metric']) : '')); ?></strong>:
                  $<?php echo esc_html($num(isset($mi['value']) ? $mi['value'] : null, 1)); ?>B
                  <?php if (isset($mi['yoy']) && $mi['yoy'] !== null) : ?> (<?php echo esc_html(($mi['yoy'] >= 0 ? '+' : '') . $pct($mi['yoy'], 0) . ' ' . $t('yoy_short')); ?>)<?php endif; ?>
                  <?php if (!empty($mi['status']) && strtolower($mi['status']) !== 'verified') : ?> <span class="aic-flag"><?php echo esc_html($status_label($mi['status'])); ?></span><?php endif; ?>
                </li>
              <?php endforeach; ?>
            </ul>
          </div>
          <?php endif; ?>

        </div>
      </div>
      <?php endif; ?>

      <!-- 6. 研究日志（最新在前；草稿仅管理员可见） -->
      <div class="aic-card">
        <h2 class="aic-h2"><?php echo esc_html($t('log_title')); ?></h2>
        <?php
        $printed = 0;
        foreach ($logs as $log) {
            $title = isset($log['title']) ? $loc($log['title']) : '';
            if ($title === '') { continue; }
            $printed++;
            ?>
            <div class="aic-log<?php echo $log['_draft'] ? ' draft' : ''; ?>">
              <div class="aic-muted">
                <?php echo esc_html($t('l_date')); ?>: <?php echo esc_html(isset($log['date']) ? $loc($log['date']) : ''); ?>
                <?php if (!empty($log['phase'])) : ?> · <?php echo esc_html($t('phase')); ?>: <?php echo esc_html($log['phase']); ?><?php endif; ?>
                <?php if (isset($log['alert_level'])) : ?> · <?php echo esc_html($t('level_word') . ' ' . $log['alert_level']); ?><?php endif; ?>
                <?php if ($log['_draft']) : ?> <span class="aic-badge draft"><?php echo esc_html($t('st_draft')); ?></span><?php endif; ?>
              </div>
              <h3><?php echo esc_html($title); ?></h3>

              <h4><?php echo esc_html($t('l_hypothesis')); ?></h4>
              <p><?php echo esc_html(isset($log['hypothesis']) ? $loc($log['hypothesis']) : ''); ?></p>

              <h4><?php echo esc_html($t('l_evidence')); ?></h4>
              <?php echo $render_items(isset($log['evidence']) ? $log['evidence'] : null); ?>

              <h4><?php echo esc_html($t('l_conflict')); ?></h4>
              <?php echo $render_items(isset($log['conflicting_signals']) ? $log['conflicting_signals'] : null); ?>

              <h4><?php echo esc_html($t('l_invalid')); ?></h4>
              <p><?php echo esc_html(isset($log['invalidation_trigger']) ? $loc($log['invalidation_trigger']) : ''); ?></p>

              <?php if (!empty($log['revision_reason'])) : ?>
                <h4><?php echo esc_html($t('l_revision')); ?></h4>
                <p><?php echo esc_html($loc($log['revision_reason'])); ?></p>
              <?php endif; ?>

              <?php if (!empty($log['addenda']) && is_array($log['addenda'])) : ?>
                <h4><?php echo esc_html($t('l_addenda')); ?></h4>
                <ul class="aic-list">
                  <?php foreach ($log['addenda'] as $ad) : if (!is_array($ad)) { continue; } ?>
                    <li><strong><?php echo esc_html(isset($ad['date']) ? $ad['date'] : ''); ?></strong> — <?php echo esc_html(isset($ad['text']) ? $loc($ad['text']) : ''); ?></li>
                  <?php endforeach; ?>
                </ul>
              <?php endif; ?>
            </div>
            <?php
        }
        if ($printed === 0) {
            echo '<div class="aic-notice">' . esc_html($t('log_empty')) . '</div>';
        }
        ?>
      </div>

    <?php endif; ?>

    <div class="aic-legal"><?php echo esc_html($t('disclaimer')); ?></div>
  </div>
</main>

<?php get_footer(); ?>
