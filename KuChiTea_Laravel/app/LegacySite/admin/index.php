<?php

// =====================================================
// 1. LOAD REQUIRED FILES
// =====================================================

// Loads database connection, sessions, and common functions.
require_once __DIR__ . '/../includes/bootstrap.php';

// Loads analytics functions for sales calculations and reports.
require_once __DIR__ . '/../includes/analytics.php';

// Loads the administrator navigation menu.
require_once __DIR__ . '/../includes/admin_nav.php';

// Loads the common admin portal layout.
require_once __DIR__ . '/../includes/portal_layout.php';


// =====================================================
// 2. INITIALIZE ADMIN PORTAL AND USER ACCESS
// =====================================================

// Starts the admin portal.
portal_start('admin');

// Allows access to branch administrators and owners.
$user = require_admin_scope(['admin', 'owner']);

// Gets the selected date range and branch filter.
[$from, $to, $branch] = filter_params();

// Restricts branch administrators to their assigned branch.
// Owners can view all branches or select a specific branch.
$branch = scoped_branch($user, $branch);

// Checks whether the logged-in user is a branch administrator.
$isAdmin = $user['role'] === 'admin';


// =====================================================
// 3. GET SALES ANALYTICS
// =====================================================

// Retrieves sales analytics for the selected date range and branch.
$A = analytics($from, $to, $branch);

// Stores current-period and previous-period analytics.
$n = $A['now'];
$pv = $A['prev'];

// Retrieves branch information for the branch filter.
$bl = branches(false);


// =====================================================
// 4. GET ADDITIONAL SALES INFORMATION
// =====================================================

// Counts today's active orders.
// Includes pending, accepted, preparing, and ready orders.
$open = q(
    "SELECT COUNT(*)
     FROM orders
     WHERE status IN ('pending','accepted','preparing','ready')
     AND DATE(created_at) = CURDATE()"
    . ($branch ? ' AND branch_id=' . (int) $branch : '')
)->fetchColumn();


// Calculates total revenue from all completed orders.
// Applies the branch filter when a specific branch is selected.
$allTime = q(
    "SELECT COALESCE(SUM(total), 0)
     FROM orders
     WHERE status = 'completed'"
    . ($branch ? ' AND branch_id=' . (int) $branch : '')
)->fetchColumn();


// =====================================================
// 5. PERCENTAGE CHANGE FUNCTION
// =====================================================

// Calculates the percentage change between the current
// and previous period.
//
// Displays "no earlier data" when there is no previous data.
// Otherwise, displays an upward or downward percentage indicator.
function delta($now, $before, $money = false)
{
    $c = pct_change((float) $now, (float) $before);

    return $c === null
        ? '<span class="text-secondary small">no earlier data</span>'
        : '<span class="delta ' . ($c >= 0 ? 'up' : 'down') . ' small">'
            . '<i class="bi bi-arrow-' . ($c >= 0 ? 'up' : 'down') . '-short"></i>'
            . abs($c) . '% vs previous period'
            . '</span>';
}


// =====================================================
// 6. DISPLAY PAGE HEADER
// =====================================================

// Displays different page titles depending on the user role.
// Branch administrators see Branch Sales Records.
// Owners see the Sales Dashboard.
portal_head(
    $isAdmin ? 'Branch sales records' : 'Sales dashboard',
    'index.php',
    admin_nav($user)
);

?>


<!-- =====================================================
     7. PAGE TITLE AND REPORT GENERATION
====================================================== -->

<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">

    <div>

        <!-- Displays the appropriate dashboard title. -->
        <h1 class="h3 mb-0">
            <?= $isAdmin ? 'Branch sales records' : 'Sales dashboard' ?>
        </h1>

        <!-- Displays the selected date range and branch name. -->
        <div class="text-secondary">

            <?= e(date('M j, Y', strtotime($from))) ?>
            –
            <?= e(date('M j, Y', strtotime($to))) ?>

            ·

            <?= $branch
                ? e(array_values(array_filter(
                    $bl,
                    fn($b) => $b['id'] == $branch
                ))[0]['name'] ?? 'Branch')
                : 'All branches'
            ?>

        </div>

    </div>


    <!-- Opens the sales report page using the selected filters. -->
    <a
        class="btn btn-soft no-print"
        href="reports.php?branch=<?= $branch ?>&from=<?= e($from) ?>&to=<?= e($to) ?>"
    >
        <i class="bi bi-file-earmark-bar-graph"></i>
        Generate report for this range
    </a>

</div>


<!-- =====================================================
     8. BRANCH AND DATE FILTER
====================================================== -->

<?php

// Displays the date range and branch selection form.
// Administrators are restricted to their own branch.
branch_filter_form($bl, $from, $to, $branch, [], '', $isAdmin);

?>


<!-- =====================================================
     9. SALES SUMMARY / KEY PERFORMANCE INDICATORS
====================================================== -->

<div class="row g-3 mb-4">

    <!-- Total Revenue -->
    <div class="col-6 col-xl-3">
        <div class="kpi">

            <div class="l">Total revenue</div>

            <div class="v">
                <?= money($n['rev']) ?>
            </div>

            <!-- Compares revenue with the previous period. -->
            <?= delta($n['rev'], $pv['rev']) ?>

        </div>
    </div>


    <!-- Completed Orders -->
    <div class="col-6 col-xl-3">
        <div class="kpi">

            <div class="l">Completed orders</div>

            <div class="v">
                <?= number_format($n['n']) ?>
            </div>

            <!-- Shows the percentage change in completed orders. -->
            <?= delta($n['n'], $pv['n']) ?>

        </div>
    </div>


    <!-- Average Order Value -->
    <div class="col-6 col-xl-3">
        <div class="kpi">

            <div class="l">Average order value</div>

            <div class="v">
                <?= money($n['aov']) ?>
            </div>

            <!-- Compares average order value with the previous period. -->
            <?= delta($n['aov'], $pv['aov']) ?>

        </div>
    </div>


    <!-- New Customers and Today's Active Orders -->
    <div class="col-6 col-xl-3">
        <div class="kpi">

            <div class="l">Cancelled orders</div>

            <div class="v">
                <?= number_format($A['cancelled']) ?>
            </div>

            <!-- Displays the number of active orders today. -->
            <span class="text-secondary small">
                <?= (int) $open ?> open orders today
            </span>

        </div>
    </div>


    <!-- Additional Revenue Information -->
    <div class="col-12">

        <div class="kpi d-flex flex-wrap justify-content-between gap-3">

            <!-- Total Revenue Since System Launch -->
            <div>

                <div class="l">
                    Revenue since launch<?= $branch ? ' (this branch)' : '' ?>
                </div>

                <div class="v">
                    <?= money($allTime) ?>
                </div>

            </div>

        </div>

    </div>

</div>


<!-- =====================================================
     10. SALES INSIGHTS
====================================================== -->

<div class="panel mb-4">

    <h2 class="h5 mb-3">
        <i class="bi bi-lightbulb text-caramel"></i>
        What the data says
    </h2>

    <!-- Displays automatically generated sales insights. -->
    <?php
    /* Show only the most important insights (max 3): warnings (red) first, then the revenue line, then the rest in order.
       Change $maxInsights to show more or fewer. The full list is still built in includes/analytics.php. */
    $maxInsights = 3;
    $all  = $A['insights'];
    $warn = array_filter($all, fn($i) => $i[0] === 'warn');
    $rev  = array_filter($all, fn($i) => $i[0] !== 'warn' && strpos($i[1], 'Revenue is') === 0);
    $rest = array_filter($all, fn($i) => $i[0] !== 'warn' && strpos($i[1], 'Revenue is') !== 0);
    $shown = array_slice(array_merge($warn, $rev, $rest), 0, $maxInsights);
    ?>
    <?php foreach ($shown as [$type, $head, $text]): ?>

        <div class="insight <?= e($type) ?>">

            <b><?= e($head) ?></b>

            <span class="text-secondary">
                <?= e($text) ?>
            </span>

        </div>

    <?php endforeach; ?>

</div>


<!-- =====================================================
     11. CHART STYLING
====================================================== -->

<style>

/* Adjusts the size of the chart period selection buttons. */
.seg .btn {
    --bs-btn-padding-y: .2rem;
    --bs-btn-padding-x: .7rem;
    font-size: .85rem;
}

/* Highlights the currently selected chart period. */
.seg .btn.on {
    background: var(--caramel);
    border-color: var(--caramel);
    color: #241510;
    font-weight: 700;
}

/* Sets the height of smaller charts. */
.chart-box--sm {
    height: 260px;
}

/* Phone layout: shorter trend chart, taller pie so the legend fits. */
@media (max-width: 575px) {
    .chart-box { height: 240px; }
    .chart-box--sm { height: 280px; }
    .chart-box--pie { height: 360px; }
}

</style>


<!-- =====================================================
     12. SALES CHARTS AND BRANCH PERFORMANCE
====================================================== -->

<div class="row g-4">


    <!-- -------------------------------------------------
         12.1 SALES TREND CHART
    -------------------------------------------------- -->

    <div class="col-12">

        <div class="panel">

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">

                <h2 class="h6 mb-0">
                    Sales trend

                    <!-- Displays the currently selected time grouping. -->
                    <span class="text-secondary fw-normal" id="trendNote"></span>
                </h2>


                <!-- Allows users to switch between daily, weekly, and monthly sales. -->
                <div class="btn-group seg" role="group" aria-label="Group sales by">

                    <button
                        type="button"
                        class="btn btn-soft on"
                        data-m="daily"
                    >
                        Day
                    </button>

                    <button
                        type="button"
                        class="btn btn-soft"
                        data-m="weekly"
                    >
                        Week
                    </button>

                    <button
                        type="button"
                        class="btn btn-soft"
                        data-m="monthly"
                    >
                        Month
                    </button>

                </div>

            </div>


            <!-- Canvas used to display the sales trend line chart. -->
            <div class="chart-box">

                <canvas
                    id="cTrend"
                    role="img"
                    aria-label="Line chart of completed-order sales over time"
                ></canvas>

            </div>

        </div>

    </div>


    <!-- -------------------------------------------------
         12.2 BEST-SELLING PRODUCTS
    -------------------------------------------------- -->

    <div class="col-lg-6">

        <div class="panel h-100">

            <h2 class="h6">
                Best-selling products

                <span class="text-secondary fw-normal">
                    (top 5, units sold)
                </span>
            </h2>

            <!-- Bar chart showing the five products with the highest units sold. -->
            <div class="chart-box chart-box--sm">

                <canvas
                    id="cProd"
                    role="img"
                    aria-label="Bar chart of the top 5 products by units sold"
                ></canvas>

            </div>

        </div>

    </div>


    <!-- -------------------------------------------------
         12.3 SALES BY PRODUCT CATEGORY
    -------------------------------------------------- -->

    <div class="col-lg-6">

        <div class="panel h-100">

            <h2 class="h6">
                Sales by product category
            </h2>

            <!-- Doughnut chart showing revenue distribution by category. -->
            <div class="chart-box chart-box--sm chart-box--pie">

                <canvas
                    id="cCat"
                    role="img"
                    aria-label="Doughnut chart of sales by product category"
                ></canvas>

            </div>

            <div class="small text-secondary mt-2">
                Item sales by category.
            </div>

        </div>

    </div>


    <!-- -------------------------------------------------
         12.4 BRANCH SALES COMPARISON
         OWNER ACCESS ONLY
    -------------------------------------------------- -->

    <?php if (!$isAdmin): ?>

        <div class="col-lg-6">

            <div class="panel h-100">

                <h2 class="h6">
                    Branch sales comparison
                </h2>

                <!-- Bar chart comparing revenue across all branches. -->
                <div class="chart-box chart-box--sm">

                    <canvas
                        id="cBranch"
                        role="img"
                        aria-label="Bar chart comparing total sales of each branch"
                    ></canvas>

                </div>

            </div>

        </div>


        <!-- -------------------------------------------------
             12.5 BRANCH PERFORMANCE TABLE
             OWNER ACCESS ONLY
        -------------------------------------------------- -->

        <div class="col-lg-6">

            <div class="panel h-100">

                <h2 class="h6">
                    Branch performance
                </h2>


                <!-- Displays the sales performance of each branch. -->
                <div class="table-responsive">

                    <table class="table mb-0">

                        <thead>
                            <tr>
                                <th>Branch</th>
                                <th class="text-end">Orders</th>
                                <th class="text-end">Revenue</th>
                            </tr>
                        </thead>


                        <tbody>

                            <!-- Loops through the sales data of all branches. -->
                            <?php foreach ($A['branches'] as $b): ?>

                                <tr>

                                    <!-- Displays the branch name. -->
                                    <td>
                                        <?= e(str_replace('Ku Chí Tea – ', '', $b['name'])) ?>
                                    </td>

                                    <!-- Displays the number of completed orders. -->
                                    <td class="text-end">
                                        <?= (int) $b['n'] ?>
                                    </td>

                                    <!-- Displays the branch revenue. -->
                                    <td class="text-end">
                                        <?= money($b['rev']) ?>
                                    </td>

                                </tr>

                            <?php endforeach; ?>


                            <!-- Displays a message if no branch sales are available. -->
                            <?php if (!$A['branches']): ?>

                                <tr>
                                    <td colspan="3" class="text-secondary">
                                        No sales in this range.
                                    </td>
                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </div>

        </div>

    <?php endif; ?>

</div>


<?php

// =====================================================
// 13. PREPARE DATA FOR JAVASCRIPT CHARTS
// =====================================================

// Gets only the top five best-selling products.
$tp = array_slice($A['products'], 0, 5);

// Organizes the analytics data that will be passed to Chart.js.
$data = [
    'daily'    => $A['daily'],
    'weekly'   => $A['weekly'],
    'monthly'  => $A['monthly'],
    'branches' => $A['branches'],
    'prods'    => $tp,
    'cats'     => $A['cats']
];


// =====================================================
// 14. LOAD CHART.JS AND INITIALIZE CHARTS
// =====================================================

// Loads Chart.js and passes the PHP analytics data to JavaScript.
portal_foot(
    '<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>

    <script>

    // =================================================
    // 14.1 CHART DATA AND GENERAL SETTINGS
    // =================================================

    // Stores the analytics data received from PHP.
    var D = ' . json_encode(
        $data,
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
    ) . ';

    // Defines the chart text color, grid color, and category colors.
    var ink = "#f2e8dc";
    var grid = "rgba(242,232,220,.1)";

    var pal = [
        "#d9a05b",
        "#a3b57a",
        "#d96b7a",
        "#7fa6a0",
        "#c9a98a",
        "#8a5a3b",
        "#e8c9c0"
    ];

    // Checks if the screen is a phone.
    var small = window.innerWidth < 576;

    // Applies the default appearance to all Chart.js charts.
    Chart.defaults.color = ink;
    Chart.defaults.font.family = "Figtree,sans-serif";
    Chart.defaults.font.size = small ? 11 : 12;
    Chart.defaults.maintainAspectRatio = false;


    // =================================================
    // 14.2 HELPER FUNCTIONS
    // =================================================

    // Formats numerical values as Philippine Peso.
    var peso = function(v) {
        return "₱" + Number(v).toLocaleString("en-PH");
    };

    // Short names of the months used in chart labels.
    var MON = [
        "Jan", "Feb", "Mar", "Apr",
        "May", "Jun", "Jul", "Aug",
        "Sep", "Oct", "Nov", "Dec"
    ];

    // Converts a date from YYYY-MM-DD into a shorter format.
    var dshort = function(d) {
        var p = d.split("-");

        return MON[+p[1] - 1] + " " + (+p[2]);
    };

    // Shortens long product or branch names in chart labels.
    var clip = function(t, n) {
        return t.length > n
            ? t.slice(0, n - 1) + "…"
            : t;
    };

    // Common settings for charts that display monetary values.
    var yMoney = {
        grid: {
            color: grid
        },
        beginAtZero: true,
        ticks: {
            callback: peso,
            maxTicksLimit: small ? 4 : 5
        }
    };

    // Displays a message when a chart has no available sales data.
    var empty = function(id) {

        var c = document.getElementById(id);

        c.parentNode.innerHTML =
            "<div class=\\"text-secondary small d-flex align-items-center justify-content-center h-100\\">" +
            "No completed orders in this date range." +
            "</div>";
    };


    // =================================================
    // 15. SALES TREND LINE CHART
    // =================================================

    // Defines how dates should appear depending on the selected period.
    var LABEL = {

        // Daily sales labels.
        daily: function(d) {
            return dshort(d);
        },

        // Weekly sales labels.
        weekly: function(d) {
            return "Week of " + dshort(d);
        },

        // Monthly sales labels.
        monthly: function(d) {
            var p = d.split("-");

            return MON[+p[1] - 1] + " " + p[0];
        }

    };

    // Descriptions displayed beside the Sales Trend title.
    var NOTE = {
        daily: "per day",
        weekly: "per week (Mon–Sun)",
        monthly: "per month"
    };


    // Initializes the sales trend line chart.
    var trend = new Chart(cTrend, {

        type: "line",

        data: {
            labels: [],

            datasets: [
                {
                    label: "Sales",
                    data: [],
                    borderColor: "#d9a05b",
                    backgroundColor: "rgba(217,160,91,.18)",
                    fill: true,
                    tension: .25,
                    pointRadius: small ? 0 : 3,
                    pointHitRadius: 20,
                    pointHoverRadius: 5,
                    pointBackgroundColor: "#d9a05b"
                }
            ]
        },

        options: {

            // Lets a tap anywhere near a point show its tooltip.
            interaction: {
                mode: "index",
                intersect: false
            },

            plugins: {

                legend: {
                    display: false
                },

                // Displays sales amount and completed orders in tooltips.
                tooltip: {

                    callbacks: {

                        label: function(c) {
                            return peso(c.parsed.y);
                        },

                        afterLabel: function(c) {

                            var r = D[mode][c.dataIndex];

                            return r.n + " completed order" +
                                (r.n == 1 ? "" : "s");
                        }

                    }

                }

            },

            scales: {
                x: {
                    grid: {
                        display: false
                    },

                    ticks: {
                        maxTicksLimit: 8,
                        maxRotation: 0,
                        autoSkip: true
                    }
                },

                y: yMoney
            }

        }

    });


    // Stores the currently selected sales period.
    var mode = "daily";


    // Updates the sales trend chart based on the selected period.
    function drawTrend(m) {

        mode = m;

        // Gets the corresponding sales data.
        var rows = D[m];

        // Updates the chart labels.
        trend.data.labels = rows.map(function(r) {
            return LABEL[m](r.d);
        });

        // Updates the sales revenue values.
        trend.data.datasets[0].data = rows.map(function(r) {
            return r.rev;
        });

        // Adjusts the number of visible date labels.
        trend.options.scales.x.ticks.maxTicksLimit =
            small ? 4 : (m == "daily" ? 8 : 12);

        // Refreshes the chart.
        trend.update();

        // Updates the selected period description.
        document.getElementById("trendNote").textContent = NOTE[m];

        // Highlights the currently selected period button.
        document.querySelectorAll(".seg .btn").forEach(function(b) {

            b.classList.toggle("on", b.dataset.m == m);

        });

    }


    // Adds click events to the Day, Week, and Month buttons.
    document.querySelectorAll(".seg .btn").forEach(function(b) {

        b.addEventListener("click", function() {
            drawTrend(b.dataset.m);
        });

    });

    // Displays daily sales by default.
    drawTrend("daily");


    // =================================================
    // 16. BEST-SELLING PRODUCTS BAR CHART
    // =================================================

    // Checks whether product sales data is available.
    if (D.prods.length) {

        new Chart(cProd, {

            type: "bar",

            data: {

                // Displays product names along the chart.
                labels: D.prods.map(function(r) {
                    return clip(r.name, small ? 14 : 26);
                }),

                datasets: [
                    {
                        // Displays the total units sold per product.
                        data: D.prods.map(function(r) {
                            return +r.qty;
                        }),

                        backgroundColor: "#a3b57a",
                        borderRadius: 6,
                        maxBarThickness: 26
                    }
                ]

            },

            options: {

                // Displays the bars horizontally.
                indexAxis: "y",

                plugins: {

                    legend: {
                        display: false
                    },

                    // Shows the number of units sold.
                    tooltip: {

                        callbacks: {

                            label: function(c) {
                                return c.parsed.x + " sold";
                            }

                        }

                    }

                },

                scales: {

                    x: {
                        grid: {
                            color: grid
                        },

                        beginAtZero: true,

                        ticks: {
                            precision: 0,
                            maxTicksLimit: 6
                        }
                    },

                    y: {
                        grid: {
                            display: false
                        }
                    }

                }

            }

        });

    } else {

        // Displays an empty-state message if there are no product sales.
        empty("cProd");

    }


    // =================================================
    // 17. SALES BY PRODUCT CATEGORY DOUGHNUT CHART
    // =================================================

    // Checks whether category sales data is available.
    if (D.cats.length) {

        // Calculates the total sales across all categories.
        var ct = D.cats.reduce(function(a, r) {
            return a + +r.rev;
        }, 0);


        // Creates a doughnut chart for category sales.
        new Chart(cCat, {

            type: "doughnut",

            data: {

                // Uses category names as chart labels.
                labels: D.cats.map(function(r) {
                    return r.name;
                }),

                datasets: [
                    {
                        // Uses category revenue as chart values.
                        data: D.cats.map(function(r) {
                            return +r.rev;
                        }),

                        backgroundColor: pal,
                        borderColor: "#2f1d16",
                        borderWidth: 2
                    }
                ]

            },

            options: {

                // Controls the size of the center hole.
                cutout: "58%",

                plugins: {

                    // Displays the category legend below the chart.
                    legend: {
                        position: "bottom",

                        labels: {
                            boxWidth: small ? 10 : 12,
                            padding: small ? 8 : 12
                        }
                    },

                    // Displays category revenue and percentage in tooltips.
                    tooltip: {

                        callbacks: {

                            label: function(c) {

                                return c.label + ": " +
                                    peso(c.parsed) + " (" +
                                    (ct
                                        ? Math.round(c.parsed / ct * 100)
                                        : 0
                                    ) + "%)";
                            }

                        }

                    }

                }

            }

        });

    } else {

        // Displays a message if there are no category sales.
        empty("cCat");

    }


    // =================================================
    // 18. BRANCH SALES COMPARISON
    // OWNER ACCESS ONLY
    // =================================================

    // Checks whether the branch comparison chart exists.
    // The chart is displayed only on the owners dashboard.
    if (window.cBranch) {

        // Checks whether branch sales data is available.
        if (D.branches.length) {

            new Chart(cBranch, {

                type: "bar",

                data: {

                    // Displays branch names without the common prefix.
                    labels: D.branches.map(function(r) {

                        return r.name.replace("Ku Chí Tea – ", "");

                    }),

                    datasets: [
                        {
                            // Displays total revenue per branch.
                            data: D.branches.map(function(r) {
                                return +r.rev;
                            }),

                            backgroundColor: "#d9a05b",
                            borderRadius: 6,
                            maxBarThickness: 46
                        }
                    ]

                },

                options: {

                    plugins: {

                        legend: {
                            display: false
                        },

                        // Displays the branch revenue in Philippine Peso.
                        tooltip: {

                            callbacks: {

                                label: function(c) {
                                    return peso(c.parsed.y);
                                }

                            }

                        }

                    },

                    scales: {

                        x: {
                            grid: {
                                display: false
                            },

                            ticks: {
                                maxRotation: 0,
                                callback: function(v) {
                                    return clip(this.getLabelForValue(v), small ? 9 : 20);
                                }
                            }
                        },

                        y: yMoney

                    }

                }

            });

        } else {

            // Displays a message if no branch sales are available.
            empty("cBranch");

        }

    }

    </script>'
);

?>