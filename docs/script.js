/**
 * Rick MCP - Interactive Documentation Engine
 * Handles bilingual switching (EN / FA), dark/light theme, client config generation,
 * interactive tool filtering, and accessible accordion behaviors.
 */

(function () {
  'use strict';

  // Translations Dictionary (Strictly adheres to R-02: No em dashes)
  const i18n = {
    en: {
      siteTitle: "Rick MCP: Enterprise Model Context Protocol Server for WordPress & WooCommerce",
      navQuickstart: "Quickstart",
      navFeatures: "Features",
      navClients: "AI Clients",
      navTools: "Tool Catalog",
      navSecurity: "Security",
      navAddons: "Add-ons",
      navFaq: "FAQ",
      githubRepo: "GitHub Repo",
      
      heroTitle: "Model Context Protocol for WordPress and WooCommerce",
      heroSubtitle: "Connect Claude Desktop, Cursor, Antigravity, Windsurf, or any MCP client directly to your WordPress site in 60 seconds with 4-tier security guardrails and 1-click snapshot rollback.",
      btnQuickstart: "Get Started in 60s",
      btnViewDocs: "Explore Tools",
      
      metricTests: "Automated Tests",
      metricTestsVal: "144 Passed",
      metricAddons: "Ecosystem Add-ons",
      metricAddonsVal: "31 Ready",
      metricPHP: "PHP Compatibility",
      metricPHPVal: "8.0 to 8.3+",
      metricZero: "Telemetry & Bloat",
      metricZeroVal: "0% (Zero)",
      
      hubTitle: "Connect Your AI Workspace",
      hubSubtitle: "Select your client below, enter your WordPress URL and API token, then copy the ready-to-use configuration.",
      siteUrlLabel: "WordPress Site URL:",
      apiTokenLabel: "MCP Scoped Token:",
      copyConfigBtn: "Copy Configuration",
      copiedNotice: "Copied to clipboard!",
      
      toolsTitle: "Modular Capabilities & Tool Catalog",
      toolsSubtitle: "Inspect available MCP tools with their strict execution tiers and parameters.",
      searchPlaceholder: "Search tools by name or description...",
      colToolName: "Tool Identifier",
      colCategory: "Category",
      colTier: "Security Tier",
      colDescription: "Capability Description",
      
      secTitle: "Enterprise 4-Tier Security Matrix",
      secSubtitle: "Every tool call passes through strict cryptographic authentication and verification gates.",
      tier1Title: "Tier 1: Read-Only",
      tier1Desc: "Safe inspections (listings, site health, options). Executes immediately without confirmation.",
      tier2Title: "Tier 2: Safe Mutations",
      tier2Desc: "Creating drafts or updating non-destructive properties with automated pre-mutation snapshots.",
      tier3Title: "Tier 3: Sensitive Operations",
      tier3Desc: "Modifying live published content, order states, or user credentials. Triggers email or webhook alerts.",
      tier4Title: "Tier 4: Destructive with Dry-Run",
      tier4Desc: "Bulk price shifts or permanent deletions. Requires a signed two-phase dry-run confirmation token.",
      
      addonsTitle: "31 Pre-Built Plugin and Theme Add-ons",
      addonsSubtitle: "Extend AI control to major WordPress page builders, forms, cache engines, and e-commerce plugins.",
      
      faqTitle: "Frequently Asked Questions",
      faqSubtitle: "Direct answers to real administrator and developer considerations.",
      
      faq1Q: "Can an AI agent publish content or delete products without administrator approval?",
      faq1A: "No. With the v1.2.0 Draft-Only policy enabled, all agent-created posts and products are constrained to draft status. Destructive operations (Tier 4) mandate a two-phase dry-run preview and a signed confirmation token with an expiring TTL.",
      
      faq2Q: "Does Rick MCP require Node.js or external Composer packages on my server?",
      faq2A: "Zero external dependencies. Rick MCP is written in pure PSR-4 PHP 8.0+ and uses the native WordPress REST API engine. The optional Stdio bridge for desktop clients runs locally on your computer via npx, requiring nothing installed on your host.",
      
      faq3Q: "How does the 1-Click Rollback system protect my site?",
      faq3A: "Before executing any update or deletion, Rick MCP automatically captures an exact serialized snapshot of the target object. Administrators can inspect the audit log and revert the mutation with a single click or CLI command.",
      
      faq4Q: "Is my WordPress data sent to any third-party analytics or external telemetry servers?",
      faq4A: "Never. Rick MCP contains 100% zero telemetry and zero external phone-home network calls. All JSON-RPC communications occur directly between your authenticated AI client and your private WordPress database.",

      footerCopy: "Rick MCP: Open source software licensed under GPLv2+. Built for modern AI engineering."
    },
    fa: {
      siteTitle: "ریک ام‌سی‌پی: سرور سازمانی پروتکل کانتکست مدل برای وردپرس و ووکامرس",
      navQuickstart: "شروع سریع",
      navFeatures: "قابلیت‌ها",
      navClients: "کلاینت‌های هوش مصنوعی",
      navTools: "کاتالوگ ابزارها",
      navSecurity: "امنیت",
      navAddons: "افزونه‌های جانبی",
      navFaq: "پرسش‌های متداول",
      githubRepo: "مخزن گیت‌هاب",
      
      heroTitle: "پروتکل کانتکست مدل (MCP) برای وردپرس و ووکامرس",
      heroSubtitle: "اتصال مستقیم کلود دسکتاپ، سرسر، آنتی‌گرویتی، ویندسرف یا هر کلاینت استاندارد به سایت وردپرسی شما در کمتر از ۶۰ ثانیه، با گیت‌های امنیتی ۴ لایه و بازگردانی فوری (رول‌بک).",
      btnQuickstart: "شروع سریع در ۶۰ ثانیه",
      btnViewDocs: "مشاهده ابزارها",
      
      metricTests: "تست‌های خودکار",
      metricTestsVal: "۱۴۴ پاس شده",
      metricAddons: "اددان‌های اکوسیستم",
      metricAddonsVal: "۳۱ افزونه آماده",
      metricPHP: "سازگاری با پی‌اچ‌پی",
      metricPHPVal: "۸.۰ تا ۸.۳+",
      metricZero: "ارسال داده و تله‌متری",
      metricZeroVal: "۰٪ (کاملاً محلی)",
      
      hubTitle: "اتصال فضای کار هوش مصنوعی",
      hubSubtitle: "کلاینت مورد نظر را انتخاب کنید، نشانی سایت و توکن دسترسی را وارد نموده و پیکربندی آماده را کپی کنید.",
      siteUrlLabel: "نشانی سایت وردپرسی:",
      apiTokenLabel: "توکن دسترسی سرور:",
      copyConfigBtn: "کپی پیکربندی",
      copiedNotice: "در حافظه کپی شد!",
      
      toolsTitle: "کاتالوگ ابزارها و قابلیت‌های ماژولار",
      toolsSubtitle: "بررسی ابزارهای فعال ام‌سی‌پی به همراه سطوح امنیتی و پارامترهای اجرایی.",
      searchPlaceholder: "جستجوی ابزار با نام یا توضیحات...",
      colToolName: "شناسه ابزار",
      colCategory: "دسته‌بندی",
      colTier: "سطح امنیتی",
      colDescription: "شرح عملکرد",
      
      secTitle: "ماتریس امنیت سازمانی ۴ لایه",
      secSubtitle: "هر فراخوانی ابزار از دروازه‌های رمزنگاری‌شده احراز هویت و بررسی اعتبارسنجی عبور می‌کند.",
      tier1Title: "سطح ۱: فقط خواندنی",
      tier1Desc: "بررسی‌های ایمن (مشاهده پست‌ها، گزارش سلامت سایت، تنظیمات). بدون نیاز به تایید اجرا می‌شود.",
      tier2Title: "سطح ۲: تغییرات ایمن",
      tier2Desc: "ایجاد پیش‌نویس‌ها یا ویرایش ویژگی‌های غیرمخرب با ذخیره خودکار اسنپ‌شات قبل از تغییر.",
      tier3Title: "سطح ۳: عملیات حساس",
      tier3Desc: "تغییر محتوای منتشرشده زنده، سفارش‌های ووکامرس یا کاربران. با ارسال اعلان ایمیل یا وبهوک.",
      tier4Title: "سطح ۴: عملیات بحرانی با درای‌ران",
      tier4Desc: "تغییر گروهی قیمت‌ها یا حذف دائمی. نیازمند پیش‌نمایش درای‌ران و توکن تایید دو مرحله‌ای.",
      
      addonsTitle: "۳۱ اددان آماده برای افزونه‌ها و قالب‌های مشهور",
      addonsSubtitle: "گسترش توانایی هوش مصنوعی به صفحه‌سازها، فرم‌سازها، افزونه‌های کش و سئو.",
      
      faqTitle: "پرسش‌های متداول",
      faqSubtitle: "پاسخ مستقیم به دغدغه‌های واقعی مدیران سایت و توسعه‌دهندگان.",
      
      faq1Q: "آیا هوش مصنوعی می‌تواند محتوایی را بدون تایید مدیر منتشر یا محصولی را حذف کند؟",
      faq1A: "خیر. با فعال‌سازی سیاست فقط پیش‌نویس (Draft-Only)، تمامی پست‌ها و محصولات در حالت پیش‌نویس ذخیره می‌شوند. عملیات بحرانی سطح ۴ نیز نیازمند پیش‌نمایش درای‌ران و تایید دو مرحله‌ای با توکن زمان‌دار هستند.",
      
      faq2Q: "آیا ریک ام‌سی‌پی به نود جی‌اس یا وابستگی‌های کامپوزر روی سرور نیاز دارد؟",
      faq2A: "بدون هیچ‌گونه وابستگی خارجی. این پلاگین با پی‌اچ‌پی استاندارد ۸.۰ و از طریق ساختار بومی REST API وردپرس کار می‌کند. بریج استاندارد برای کلاینت‌های دسکتاپ نیز به صورت محلی روی رایانه شما اجرا می‌شود.",
      
      faq3Q: "سیستم رول‌بک تک‌کلیکی چگونه از سایت محافظت می‌کند؟",
      faq3A: "پیش از اجرای هرگونه ویرایش یا حذف، وضعیت قبلی آبجکت به صورت یک اسنپ‌شات رمزنگاری‌شده در دیتابیس ثبت می‌شود. مدیران می‌توانند در بخش لاگ لاگ‌های حسابرسی هر تغییری را با یک کلیک به حالت اول بازگردانند.",
      
      faq4Q: "آیا اطلاعات وردپرس من به هیچ سرور خارجی یا سیستم تحلیل داده ارسال می‌شود؟",
      faq4A: "به هیچ وجه. ریک ام‌سی‌پی دارای ۱۰۰٪ صفر تله‌متری است. تمامی درخواست‌ها منحصراً میان کلاینت هوش مصنوعی شما و دیتابیس اختصاصی وردپرس‌تان رد و بدل می‌شوند.",

      footerCopy: "ریک ام‌سی‌پی: نرم‌افزار متن‌باز تحت مجوز عمومی گنو (GPLv2+). طراحی‌شده برای توسعه‌دهندگان پیشرو."
    }
  };

  // Tool Catalog Data
  const toolsData = [
    { name: "wp_mcp_get_post", cat: "content", tier: 1, desc_en: "Retrieve full post details, Gutenberg block tree, and metadata.", desc_fa: "دریافت جزئیات کامل پست، ساختار بلوک‌های گوتنبرگ و متادیتا." },
    { name: "wp_mcp_list_posts", cat: "content", tier: 1, desc_en: "Search and filter posts by post type, status, category, or keyword.", desc_fa: "جستجو و فیلتر پست‌ها بر اساس نوع، وضعیت، دسته‌بندی یا کلیدواژه." },
    { name: "wp_mcp_create_post", cat: "content", tier: 2, desc_en: "Create a new post or page with Gutenberg block structures or HTML.", desc_fa: "ایجاد پست یا برگه جدید با ساختار بلوک گوتنبرگ یا کد HTML." },
    { name: "wp_mcp_update_post", cat: "content", tier: 2, desc_en: "Update existing post content, title, excerpt, or custom fields with snapshot safety.", desc_fa: "ویرایش محتوا، عنوان یا زمینه‌های دلخواه پست با پشتیبان‌گیری خودکار." },
    { name: "wp_mcp_delete_post", cat: "content", tier: 4, desc_en: "Move post to trash or permanently remove with pre-mutation snapshot.", desc_fa: "انتقال پست به زباله‌دان یا حذف دائم با ثبت اسنپ‌شات بازگردانی." },
    { name: "wp_mcp_woo_manage_products", cat: "woo", tier: 2, desc_en: "Inspect, create, and update simple and variable WooCommerce products.", desc_fa: "مدیریت، ساخت و ویرایش محصولات ساده و متغیر ووکامرس." },
    { name: "wp_mcp_woo_manage_orders", cat: "woo", tier: 3, desc_en: "Search customer orders, review line items, and update order statuses.", desc_fa: "بررسی سفارش‌های مشتریان، اقلام سبد و به‌روزرسانی وضعیت سفارش." },
    { name: "wp_mcp_woo_manage_variations", cat: "woo", tier: 2, desc_en: "Manage product variations, SKUs, inventory counts, and price tiers.", desc_fa: "مدیریت متغیرهای محصول، شناسه‌های انبار و قیمت‌گذاری." },
    { name: "wp_mcp_woo_manage_reviews", cat: "woo", tier: 2, desc_en: "Approve, moderate, trash, or reply to customer product reviews.", desc_fa: "بررسی، تایید، حذف یا پاسخ‌دهی به نظرات خریداران محصولات." },
    { name: "wp_mcp_upload_media", cat: "media", tier: 2, desc_en: "Upload image assets via Base64 with strict MIME validation.", desc_fa: "بارگذاری تصاویر با رمزگذاری Base64 و راستی‌آزمایی دقیق نوع فایل." },
    { name: "wp_mcp_set_post_featured_image", cat: "media", tier: 2, desc_en: "Assign or detach the featured thumbnail of any post or product.", desc_fa: "تنظیم یا حذف تصویر شاخص برای انواع نوشته‌ها و محصولات." },
    { name: "wp_mcp_get_system_info", cat: "system", tier: 1, desc_en: "Inspect WordPress version, PHP environment, active modules, and DB health.", desc_fa: "بررسی وضعیت نگارش وردپرس، مشخصات سرور، ماژول‌ها و پایگاه داده." },
    { name: "wp_mcp_manage_plugins", cat: "system", tier: 3, desc_en: "View installed plugins and manage activation status with self-lockout prevention.", desc_fa: "مشاهده افزونه‌های نصب‌شده و تغییر وضعیت با جلوگیری از قفل‌شدن خودکار." },
    { name: "wp_mcp_elementor_manage", cat: "addons", tier: 2, desc_en: "Inspect and update Elementor page builder JSON widgets and templates.", desc_fa: "بررسی و ویرایش ویجت‌ها و ساختار صفحه‌ساز المنتور." },
    { name: "wp_mcp_acf_manage_fields", cat: "addons", tier: 2, desc_en: "Read and update Advanced Custom Fields across posts, terms, and options.", desc_fa: "مشاهده و ویرایش زمینه‌های پیشرفته دلخواه (ACF) در انواع بخش‌ها." },
    { name: "wp_mcp_litespeed_purge", cat: "addons", tier: 1, desc_en: "Trigger instant LiteSpeed cache purges by URL or global tag.", desc_fa: "پاک‌سازی فوری کش لایت‌اسپید برای یک برگه یا به شکل سراسری." }
  ];

  // 31 Supported Add-ons
  const addonsList = [
    "WooCommerce", "WooCommerce Subscriptions", "Advanced Custom Fields (ACF)", "Elementor",
    "Gravity Forms", "WPForms", "Fluent Forms", "Formidable Forms", "Contact Form 7",
    "LiteSpeed Cache", "WP Rocket", "UpdraftPlus", "Wordfence Security",
    "Rank Math SEO", "Yoast SEO", "WPML", "Polylang", "Redirection",
    "Tutor LMS", "LearnDash", "MemberPress", "Easy Digital Downloads",
    "Meta Box", "Pods Framework", "JetEngine", "Spectra", "Bricks Builder", "Divi",
    "Astra Theme", "WoodMart Theme", "Flatsome Theme", "Kadence Theme", "Jannah Theme"
  ];

  // State Management
  let currentLang = localStorage.getItem("wp_mcp_lang") || "en";
  let currentTheme = localStorage.getItem("wp_mcp_theme") || "dark";
  let activeTab = "cursor";
  let activeCategory = "all";
  let searchQuery = "";

  // Elements
  const langToggleBtn = document.getElementById("lang-toggle-btn");
  const themeToggleBtn = document.getElementById("theme-toggle-btn");
  const mobileMenuBtn = document.getElementById("mobile-menu-btn");
  const siteNav = document.getElementById("site-nav");
  const clientTabs = document.querySelectorAll(".tab-btn");
  const siteUrlInput = document.getElementById("site-url-input");
  const apiTokenInput = document.getElementById("api-token-input");
  const configOutput = document.getElementById("config-output");
  const copyConfigBtn = document.getElementById("copy-config-btn");
  const copyToast = document.getElementById("copy-toast");
  const toolsTbody = document.getElementById("tools-tbody");
  const toolSearch = document.getElementById("tool-search");
  const filterPills = document.querySelectorAll(".filter-pill");
  const addonsContainer = document.getElementById("addons-container");

  // Initialize Theme
  function applyTheme(theme) {
    document.documentElement.setAttribute("data-theme", theme);
    localStorage.setItem("wp_mcp_theme", theme);
    currentTheme = theme;
    if (themeToggleBtn) {
      themeToggleBtn.setAttribute("aria-label", theme === "dark" ? "Switch to light theme" : "تغییر به پوسته تاریک");
      themeToggleBtn.innerHTML = theme === "dark" 
        ? '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="5"/><path d="M12 1v2M12 21v2M4.22 4.22l1.42 1.42M18.36 18.36l1.42 1.42M1 12h2M21 12h2M4.22 19.78l1.42-1.42M18.36 5.64l1.42-1.42"/></svg>'
        : '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>';
    }
  }

  // Initialize Language
  function applyLanguage(lang) {
    currentLang = lang;
    localStorage.setItem("wp_mcp_lang", lang);
    const dict = i18n[lang];

    document.documentElement.setAttribute("lang", lang);
    document.documentElement.setAttribute("dir", lang === "fa" ? "rtl" : "ltr");
    document.title = dict.siteTitle;

    // Update all elements with data-i18n
    document.querySelectorAll("[data-i18n]").forEach(el => {
      const key = el.getAttribute("data-i18n");
      if (dict[key]) {
        el.textContent = dict[key];
      }
    });

    // Update Placeholders
    if (toolSearch) {
      toolSearch.placeholder = dict.searchPlaceholder;
    }

    if (langToggleBtn) {
      langToggleBtn.textContent = lang === "fa" ? "English" : "فارسی";
      langToggleBtn.setAttribute("aria-label", lang === "fa" ? "Change language to English" : "تغییر زبان به فارسی");
    }

    renderTools();
    renderConfigSnippet();
  }

  // Client Config Snippet Generator
  function renderConfigSnippet() {
    const rawUrl = (siteUrlInput && siteUrlInput.value.trim()) || "https://example.com";
    const cleanUrl = rawUrl.replace(/\/+$/, "");
    const token = (apiTokenInput && apiTokenInput.value.trim()) || "wpmcp_live_YOUR_TOKEN_HERE";

    let snippet = "";
    if (activeTab === "cursor" || activeTab === "antigravity" || activeTab === "windsurf") {
      snippet = JSON.stringify({
        "mcpServers": {
          "rickmcp": {
            "url": cleanUrl + "/wp-json/wp-mcp/v1/mcp",
            "headers": {
              "Authorization": "Bearer " + token
            }
          }
        }
      }, null, 2);
    } else if (activeTab === "claude") {
      snippet = JSON.stringify({
        "mcpServers": {
          "rickmcp": {
            "command": "npx",
            "args": [
              "-y",
              "@m4tinbeigi/wp-mcp-bridge",
              "--url",
              cleanUrl,
              "--key",
              token
            ]
          }
        }
      }, null, 2);
    } else if (activeTab === "vscode") {
      snippet = JSON.stringify({
        "mcp": {
          "servers": {
            "rickmcp": {
              "type": "sse",
              "url": cleanUrl + "/wp-json/wp-mcp/v1/mcp",
              "headers": {
                "Authorization": "Bearer " + token
              }
            }
          }
        }
      }, null, 2);
    } else if (activeTab === "wpcli") {
      snippet = `# Verify active Rick MCP installation & tokens via WP-CLI\nwp rickmcp status\n\n# Generate a new administrative scoped token\nwp rickmcp token create --name="Dev Agent" --role=administrator\n\n# Inspect recent snapshot audit events\nwp rickmcp audit list --limit=10\n\n# Revert an accidental mutation\nwp rickmcp rollback <SNAPSHOT_ID>`;
    }

    if (configOutput) {
      configOutput.textContent = snippet;
    }
  }

  // Render Tool Catalog
  function renderTools() {
    if (!toolsTbody) return;

    const query = searchQuery.toLowerCase().trim();
    const filtered = toolsData.filter(item => {
      const matchCat = (activeCategory === "all" || item.cat === activeCategory);
      const desc = currentLang === "fa" ? item.desc_fa : item.desc_en;
      const matchSearch = !query || item.name.toLowerCase().includes(query) || desc.toLowerCase().includes(query);
      return matchCat && matchSearch;
    });

    if (filtered.length === 0) {
      toolsTbody.innerHTML = `<tr><td colspan="4" style="text-align:center; padding: 2rem; color: var(--text-muted);">${currentLang === "fa" ? "هیچ ابزاری با این مشخصات یافت نشد." : "No tools found matching your search."}</td></tr>`;
      return;
    }

    toolsTbody.innerHTML = filtered.map(t => {
      const desc = currentLang === "fa" ? t.desc_fa : t.desc_en;
      let tierLabel = `Tier ${t.tier}`;
      if (t.tier === 1) tierLabel += currentLang === "fa" ? ": خواندنی" : ": Read-Only";
      else if (t.tier === 2) tierLabel += currentLang === "fa" ? ": تغییرات ایمن" : ": Safe Mutation";
      else if (t.tier === 3) tierLabel += currentLang === "fa" ? ": حساس" : ": Sensitive";
      else if (t.tier === 4) tierLabel += currentLang === "fa" ? ": بحرانی" : ": Destructive";

      return `
        <tr>
          <td><code class="tool-name-code">${t.name}</code></td>
          <td><span style="text-transform: capitalize;">${t.cat}</span></td>
          <td><span class="tier-badge tier-${t.tier}">${tierLabel}</span></td>
          <td>${desc}</td>
        </tr>
      `;
    }).join("");
  }

  // Render Add-ons
  function renderAddons() {
    if (!addonsContainer) return;
    addonsContainer.innerHTML = addonsList.map(name => {
      return `<div class="addon-chip"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20 6L9 17l-5-5"/></svg><span>${name}</span></div>`;
    }).join("");
  }

  // Setup Event Handlers
  function initEvents() {
    // Language Switcher
    if (langToggleBtn) {
      langToggleBtn.addEventListener("click", () => {
        applyLanguage(currentLang === "en" ? "fa" : "en");
      });
    }

    // Theme Switcher
    if (themeToggleBtn) {
      themeToggleBtn.addEventListener("click", () => {
        applyTheme(currentTheme === "dark" ? "light" : "dark");
      });
    }

    // Mobile Menu Toggle (R-26, R-32)
    if (mobileMenuBtn && siteNav) {
      mobileMenuBtn.addEventListener("click", () => {
        const isExpanded = mobileMenuBtn.getAttribute("aria-expanded") === "true";
        mobileMenuBtn.setAttribute("aria-expanded", !isExpanded);
        siteNav.classList.toggle("is-active", !isExpanded);
      });

      // Close on Escape
      document.addEventListener("keydown", (e) => {
        if (e.key === "Escape" && siteNav.classList.contains("is-active")) {
          siteNav.classList.remove("is-active");
          mobileMenuBtn.setAttribute("aria-expanded", "false");
          mobileMenuBtn.focus();
        }
      });
    }

    // Tabs
    clientTabs.forEach(tab => {
      tab.addEventListener("click", () => {
        clientTabs.forEach(t => t.setAttribute("aria-selected", "false"));
        tab.setAttribute("aria-selected", "true");
        activeTab = tab.getAttribute("data-tab");
        renderConfigSnippet();
      });
    });

    // Inputs Live Update
    if (siteUrlInput) siteUrlInput.addEventListener("input", renderConfigSnippet);
    if (apiTokenInput) apiTokenInput.addEventListener("input", renderConfigSnippet);

    // Copy to Clipboard (R-26)
    if (copyConfigBtn && configOutput) {
      copyConfigBtn.addEventListener("click", () => {
        const text = configOutput.textContent;
        navigator.clipboard.writeText(text).then(() => {
          if (copyToast) {
            copyToast.textContent = i18n[currentLang].copiedNotice;
            copyToast.removeAttribute("hidden");
            setTimeout(() => {
              copyToast.setAttribute("hidden", "true");
            }, 2500);
          }
        });
      });
    }

    // Filter Pills
    filterPills.forEach(pill => {
      pill.addEventListener("click", () => {
        filterPills.forEach(p => p.setAttribute("aria-pressed", "false"));
        pill.setAttribute("aria-pressed", "true");
        activeCategory = pill.getAttribute("data-category");
        renderTools();
      });
    });

    // Tool Search
    if (toolSearch) {
      toolSearch.addEventListener("input", (e) => {
        searchQuery = e.target.value;
        renderTools();
      });
    }

    // FAQ Accordion (R-26, R-32)
    document.querySelectorAll(".faq-question").forEach(btn => {
      btn.addEventListener("click", () => {
        const isExpanded = btn.getAttribute("aria-expanded") === "true";
        const answerId = btn.getAttribute("aria-controls");
        const answer = document.getElementById(answerId);
        if (answer) {
          if (isExpanded) {
            btn.setAttribute("aria-expanded", "false");
            answer.setAttribute("hidden", "true");
          } else {
            btn.setAttribute("aria-expanded", "true");
            answer.removeAttribute("hidden");
          }
        }
      });
    });
  }

  // DOM Content Loaded
  document.addEventListener("DOMContentLoaded", () => {
    applyTheme(currentTheme);
    applyLanguage(currentLang);
    renderAddons();
    initEvents();
  });
})();
