import Chart from 'chart.js/auto';
import './admin-access';

const element = document.getElementById('admin-chart');
if (element) {
    const payload = JSON.parse(element.dataset.chart);
    new Chart(element, {
        type: 'line',
        data: {
            labels: payload.labels,
            datasets: [
                {
                    label: 'Wallet deposits (ETB)',
                    data: payload.deposits,
                    borderColor: '#312e81',
                    backgroundColor: 'rgba(49, 46, 129, 0.08)',
                    fill: true,
                    tension: 0.35,
                },
                {
                    label: 'Participation fees (ETB)',
                    data: payload.fees,
                    borderColor: '#047857',
                    backgroundColor: 'rgba(4, 120, 87, 0.08)',
                    fill: true,
                    tension: 0.35,
                },
            ],
        },
        options: {
            responsive: true,
            plugins: { legend: { position: 'bottom' } },
            scales: { y: { beginAtZero: true } },
        },
    });
}

const status = document.getElementById('status-chart');
if (status) {
    const payload = JSON.parse(status.dataset.chart);
    new Chart(status, {
        type: 'doughnut',
        data: {
            labels: payload.labels,
            datasets: [{
                data: payload.values,
                backgroundColor: ['#312e81', '#047857', '#b45309', '#9f1239', '#57534e', '#6366f1'],
            }],
        },
        options: { plugins: { legend: { position: 'bottom' } } },
    });
}

document.querySelectorAll('[data-report-chart]').forEach((canvas) => {
    const payload = JSON.parse(canvas.dataset.reportChart);
    new Chart(canvas, {
        type: payload.type || 'line',
        data: payload.data,
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: { legend: { position: 'bottom' } },
            scales: payload.type === 'doughnut' ? undefined : { y: { beginAtZero: true } },
        },
    });
});
