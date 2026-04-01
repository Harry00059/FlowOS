<script setup>
import { Chart, registerables } from 'chart.js';
import { onMounted, onUnmounted, ref, watch } from 'vue';

Chart.register(...registerables);

const props = defineProps({
    scores: { type: Object, default: null },
});

const canvasRef = ref(null);
let chart = null;

function rebuild() {
    const el = canvasRef.value;
    if (!el || !props.scores || typeof props.scores !== 'object') {
        return;
    }

    const s = props.scores;
    const labels = ['Reliability', 'Stability', 'Activity'];
    const data = [
        Number(s.reliability_score ?? 0),
        Number(s.workflow_stability ?? 0),
        Number(s.activity_score ?? 0),
    ];

    if (chart) {
        chart.destroy();
        chart = null;
    }

    chart = new Chart(el, {
        type: 'bar',
        data: {
            labels,
            datasets: [
                {
                    label: 'FlowCrew health scores',
                    data,
                    backgroundColor: [
                        'rgba(139, 92, 246, 0.45)',
                        'rgba(59, 130, 246, 0.45)',
                        'rgba(34, 211, 238, 0.35)',
                    ],
                    borderColor: [
                        'rgba(167, 139, 250, 0.95)',
                        'rgba(96, 165, 250, 0.95)',
                        'rgba(34, 211, 238, 0.85)',
                    ],
                    borderWidth: 1,
                    borderRadius: 6,
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: {
                    beginAtZero: true,
                    max: 100,
                    grid: { color: 'rgba(255,255,255,0.06)' },
                    ticks: { color: 'rgba(255,255,255,0.45)', font: { size: 10 } },
                },
                x: {
                    grid: { display: false },
                    ticks: { color: 'rgba(255,255,255,0.45)', font: { size: 10 } },
                },
            },
            plugins: {
                legend: { display: false },
            },
        },
    });
}

onMounted(rebuild);
watch(
    () => props.scores,
    () => rebuild(),
    { deep: true },
);
onUnmounted(() => {
    if (chart) {
        chart.destroy();
        chart = null;
    }
});
</script>

<template>
    <div class="h-40 w-full min-w-0">
        <canvas ref="canvasRef" />
    </div>
</template>
