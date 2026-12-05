<script setup>
import { ref, onMounted, watch } from 'vue';

const props = defineProps({
    modelValue: { type: String, default: null },
    width: { type: Number, default: 400 },
    height: { type: Number, default: 150 },
});

const emit = defineEmits(['update:modelValue']);

const canvasRef = ref(null);
let ctx = null;
let drawing = false;
let lastX = 0;
let lastY = 0;

function getContext() {
    if (!ctx && canvasRef.value) {
        ctx = canvasRef.value.getContext('2d');
        ctx.lineWidth = 2;
        ctx.lineCap = 'round';
        ctx.lineJoin = 'round';
        ctx.strokeStyle = '#000000';
    }
    return ctx;
}

function loadFromValue() {
    const c = getContext();
    if (!c || !canvasRef.value) return;
    c.clearRect(0, 0, props.width, props.height);
    if (props.modelValue) {
        const img = new Image();
        img.onload = () => c.drawImage(img, 0, 0);
        img.src = props.modelValue;
    }
}

onMounted(() => {
    getContext();
    loadFromValue();
});

watch(
    () => props.modelValue,
    (val) => {
        if (!drawing && canvasRef.value) {
            // Solo recargar si el valor externo cambio y no estamos dibujando
            const c = getContext();
            if (!c) return;
            if (!val) {
                c.clearRect(0, 0, props.width, props.height);
            }
        }
    }
);

function getCoords(e) {
    const rect = canvasRef.value.getBoundingClientRect();
    const scaleX = canvasRef.value.width / rect.width;
    const scaleY = canvasRef.value.height / rect.height;
    let clientX, clientY;
    if (e.touches && e.touches.length > 0) {
        clientX = e.touches[0].clientX;
        clientY = e.touches[0].clientY;
    } else {
        clientX = e.clientX;
        clientY = e.clientY;
    }
    return {
        x: (clientX - rect.left) * scaleX,
        y: (clientY - rect.top) * scaleY,
    };
}

function startDraw(e) {
    if (e.cancelable) e.preventDefault();
    drawing = true;
    const { x, y } = getCoords(e);
    lastX = x;
    lastY = y;
}

function moveDraw(e) {
    if (!drawing) return;
    if (e.cancelable) e.preventDefault();
    const c = getContext();
    if (!c) return;
    const { x, y } = getCoords(e);
    c.beginPath();
    c.moveTo(lastX, lastY);
    c.lineTo(x, y);
    c.stroke();
    lastX = x;
    lastY = y;
}

function endDraw(e) {
    if (!drawing) return;
    if (e && e.cancelable) e.preventDefault();
    drawing = false;
    if (canvasRef.value) {
        const dataUrl = canvasRef.value.toDataURL('image/png');
        emit('update:modelValue', dataUrl);
    }
}

function clearCanvas() {
    const c = getContext();
    if (!c) return;
    c.clearRect(0, 0, props.width, props.height);
    emit('update:modelValue', null);
}
</script>

<template>
    <div class="signature-canvas-wrapper">
        <canvas
            ref="canvasRef"
            :width="width"
            :height="height"
            class="signature-canvas"
            @mousedown="startDraw"
            @mousemove="moveDraw"
            @mouseup="endDraw"
            @mouseleave="endDraw"
            @touchstart.prevent="startDraw"
            @touchmove.prevent="moveDraw"
            @touchend.prevent="endDraw"
        ></canvas>
        <div class="mt-1">
            <v-btn variant="text" size="small" @click="clearCanvas">
                Limpiar firma
            </v-btn>
        </div>
    </div>
</template>

<style scoped>
.signature-canvas {
    border: 1px solid #ccc;
    border-radius: 4px;
    touch-action: none;
    display: block;
    background-color: #fff;
    max-width: 100%;
}
</style>
