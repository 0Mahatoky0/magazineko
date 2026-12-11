document.addEventListener('DOMContentLoaded', async () => {
    const canvas = document.getElementById('evolutionChart');
    const metricSelect = document.getElementById('chart-metric');
    const dateFromInput = document.getElementById('date_from');
    const dateToInput = document.getElementById('date_to');

    if (!canvas || !metricSelect || typeof Chart === 'undefined') {
        return;
    }

    const params = new URLSearchParams();
    const dateFrom = dateFromInput?.value?.trim() || '';
    const dateTo = dateToInput?.value?.trim() || '';

    if (dateFrom) {
        params.set('date_from', dateFrom);
    }
    if (dateTo) {
        params.set('date_to', dateTo);
    }

    const queryString = params.toString();
    const url = queryString ? `/api/dashboard/evolution?${queryString}` : '/api/dashboard/evolution';

    let chartData = {
        labels: [],
        revenue: [],
        paid_revenue: [],
        orders_count: []
    };

    try {
        const response = await fetch(url, {
            headers: {
                'Accept': 'application/json'
            }
        });
        const payload = await response.json();

        if (!response.ok || !payload.success || !payload.data) {
            console.error(payload.error || 'Erreur lors du chargement des données d\'évolution.');
            return;
        }

        chartData = payload.data;
    } catch (error) {
        console.error('Erreur réseau lors de la récupération des statistiques :', error);
        return;
    }

    const buildDatasets = (metric) => {
        if (metric === 'orders_count') {
            return [
                {
                    label: 'Nombre de commandes',
                    data: chartData.orders_count || [],
                    backgroundColor: 'rgba(37, 99, 235, 0.75)',
                    borderColor: 'rgb(37, 99, 235)',
                    borderWidth: 1
                }
            ];
        }

        return [
            {
                label: "Chiffre d'affaires total (Ar)",
                data: chartData.revenue || [],
                backgroundColor: 'rgba(16, 185, 129, 0.75)',
                borderColor: 'rgb(16, 185, 129)',
                borderWidth: 1
            },
            {
                label: 'Encaissé (Ar)',
                data: chartData.paid_revenue || [],
                backgroundColor: 'rgba(59, 130, 246, 0.75)',
                borderColor: 'rgb(59, 130, 246)',
                borderWidth: 1
            }
        ];
    };

    const chart = new Chart(canvas, {
        type: 'bar',
        data: {
            labels: chartData.labels || [],
            datasets: buildDatasets(metricSelect.value)
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        precision: 0
                    }
                }
            }
        }
    });

    metricSelect.addEventListener('change', () => {
        chart.data.datasets = buildDatasets(metricSelect.value);
        chart.update();
    });
});