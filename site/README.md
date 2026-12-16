# site/ — 网站文件的存档副本

这里存放 minerva-invest.eu 上 AI Capital Cycle 页面使用的两个文件：

- `ai-capital-data.json` → 上传到 `wp-content/themes/minerva/ai-capital-data.json`
- `page-ai-capital-cycle.php` → 上传到 `wp-content/themes/minerva/page-ai-capital-cycle.php`

网站上的版本才是线上版本；这里是可追溯的存档。每次更新先在这里改（通过 PR），
合并后再上传到 Hostinger 并清 LiteSpeed 缓存。git 历史保留每一版，旧结论不会被覆盖丢失。

`data/ai-history/` 由 GitHub Actions 每周自动从 SEC EDGAR 重算（见 .github/workflows/ai-history-snapshot.yml）。
