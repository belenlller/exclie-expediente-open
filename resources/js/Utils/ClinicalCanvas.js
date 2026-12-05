export class ClinicalCanvas {
    constructor() {
        if (typeof window !== 'undefined' && !CanvasRenderingContext2D.prototype.roundRect) {
            CanvasRenderingContext2D.prototype.roundRect = function (x, y, w, h, r) {
                if (w < 2 * r) r = w / 2;
                if (h < 2 * r) r = h / 2;
                this.beginPath();
                this.moveTo(x + r, y);
                this.arcTo(x + w, y, x + w, y + h, r);
                this.arcTo(x + w, y + h, x, y + h, r);
                this.arcTo(x, y + h, x, y, r);
                this.arcTo(x, y, x + w, y, r);
                this.closePath();
                return this;
            };
        }
    }

    static fitCanvas(canvas) {
        if (!canvas) return null;
        const dpr = Math.max(1, Math.min(2, window.devicePixelRatio || 1));
        const rect = canvas.getBoundingClientRect();
        const w = Math.max(10, Math.floor(rect.width));
        const h = Math.max(10, Math.floor(rect.height));

        // Evitar redimensionar si ya tiene el tamaño correcto (ahorra GPU)
        if (canvas.width !== Math.floor(w * dpr) || canvas.height !== Math.floor(h * dpr)) {
            canvas.width = Math.floor(w * dpr);
            canvas.height = Math.floor(h * dpr);
        }

        const ctx = canvas.getContext('2d');
        // Reset transform para evitar acumulación
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        return { ctx, w, h };
    }

    static easeOutCubic(x) {
        return 1 - Math.pow(1 - x, 3);
    }

    static cssVar(name) {
        if (typeof document === 'undefined') return '#000'; // SSR safety
        return getComputedStyle(document.body).getPropertyValue(name).trim();
    }

    /**
     * Dibuja tendencia + corredor de referencia
     */
    static drawTrendCorridor(canvas, points, ref, progress = 1, opts = {}) {
        const fit = this.fitCanvas(canvas);
        if (!fit) return;
        const { ctx, w, h } = fit;

        ctx.clearRect(0, 0, w, h);

        if (!points || points.length === 0) return;

        const pad = opts.pad || 10;
        const innerW = w - pad * 2;
        const innerH = h - pad * 2;
        const padY = opts.padY || 0;

        // Determinar min/max Y incluyendo el rango de referencia
        const values = points.map(p => p.value);
        // Asegurar que el rango warning siempre esté visible para contexto
        const allY = [...values, ref?.warn?.[0] ?? 0, ref?.warn?.[1] ?? 100];

        let minV = Math.min(...allY) - padY;
        let maxV = Math.max(...allY) + padY;

        // Evitar división por cero
        if (maxV === minV) { maxV += 1; minV -= 1; }

        const xAt = (i) => pad + (innerW * (points.length === 1 ? 0.5 : i / (points.length - 1)));
        const yAt = (v) => pad + (innerH * (1 - (v - minV) / (maxV - minV)));

        // 1. Fondo de Rango Normal (Corredor Verde)
        if (ref?.normal) {
            const yN1 = yAt(ref.normal[1]); // Límite superior normal
            const yN0 = yAt(ref.normal[0]); // Límite inferior normal
            ctx.globalAlpha = 0.14;
            ctx.fillStyle = this.cssVar('--good') || '#22c55e';
            // Dibujar rectángulo
            const top = Math.min(yN0, yN1);
            const height = Math.abs(yN0 - yN1);
            ctx.fillRect(pad, top, innerW, height);
            ctx.globalAlpha = 1;

            // Borde guía
            ctx.strokeStyle = this.cssVar('--stroke') || '#1f2a44';
            ctx.lineWidth = 1;
            ctx.beginPath();
            ctx.roundRect(pad, pad, innerW, innerH, 10);
            ctx.stroke();
        }

        // 2. Línea de tendencia animada
        const count = Math.max(1, Math.floor(points.length * this.easeOutCubic(progress))); // Puntos a dibujar según progreso
        if (count < 1) return;

        ctx.lineWidth = 2.5;
        ctx.strokeStyle = this.cssVar('--info') || '#60a5fa';
        ctx.beginPath();
        for (let i = 0; i < count; i++) {
            const x = xAt(i);
            const y = yAt(points[i].value);
            if (i === 0) ctx.moveTo(x, y); else ctx.lineTo(x, y);
        }
        ctx.stroke();

        // 3. Puntos individuales
        for (let i = 0; i < count; i++) {
            const p = points[i];
            const x = xAt(i);
            const y = yAt(p.value);

            // Clasificar color del punto
            const status = this.classify(p.value, ref);
            const c = status === 'normal' ? (this.cssVar('--good') || '#22c55e')
                : status === 'warn' ? (this.cssVar('--warn') || '#f59e0b')
                    : (this.cssVar('--bad') || '#ef4444');

            ctx.fillStyle = c;
            ctx.globalAlpha = 0.95;
            ctx.beginPath();
            ctx.arc(x, y, 3.7, 0, Math.PI * 2);
            ctx.fill();
            ctx.globalAlpha = 1;
        }

        // 4. Marcador pulsante (solo si la animación terminó o es el último punto visible)
        if (progress > 0.8) {
            const last = points[points.length - 1];
            const lx = xAt(points.length - 1);
            const ly = yAt(last.value);

            const pulse = 0.5 + 0.5 * Math.sin(performance.now() / 240);
            const status = this.classify(last.value, ref);
            const c = status === 'normal' ? (this.cssVar('--good') || '#22c55e')
                : status === 'warn' ? (this.cssVar('--warn') || '#f59e0b')
                    : (this.cssVar('--bad') || '#ef4444');

            ctx.strokeStyle = c;
            ctx.lineWidth = 2;
            ctx.globalAlpha = 0.35;
            ctx.beginPath();
            ctx.arc(lx, ly, 10 + pulse * 4, 0, Math.PI * 2);
            ctx.stroke();
            ctx.globalAlpha = 1;

            // Dot central
            ctx.fillStyle = c;
            ctx.beginPath();
            ctx.arc(lx, ly, 5.5, 0, Math.PI * 2);
            ctx.fill();
        }
    }

    /**
     * Termómetro vertical
     */
    static drawThermometer(canvas, current, ref, progress = 1) {
        const fit = this.fitCanvas(canvas);
        if (!fit) return;
        const { ctx, w, h } = fit;

        ctx.clearRect(0, 0, w, h);

        const pad = 10;
        const tubeW = 16;
        const tubeH = h - pad * 2;
        const x = Math.floor(w * 0.18);
        const y = pad;

        // Background Frame
        ctx.strokeStyle = this.cssVar('--stroke') || '#ccc';
        ctx.lineWidth = 1;
        ctx.beginPath();
        ctx.roundRect(pad, pad, w - pad * 2, h - pad * 2, 12);
        ctx.stroke();

        // Tube background
        ctx.fillStyle = this.cssVar('--panel2') || '#0c1324';
        ctx.beginPath();
        ctx.roundRect(x, y, tubeW, tubeH, 999);
        ctx.fill();

        if (!ref?.warn) return;

        // Scale geometry (based on warn range for visibility)
        const minV = ref.warn[0];
        const maxV = ref.warn[1];

        // Calcular altura de llenado
        const t = (current - minV) / (maxV - minV);
        const clamped = Math.max(0, Math.min(1, t));

        const fillH = tubeH * clamped * this.easeOutCubic(progress);
        const fy = y + (tubeH - fillH); // Y coordinate (canvas is inverted Y)

        const status = this.classify(current, ref);
        const c = status === 'normal' ? (this.cssVar('--good') || '#22c55e')
            : status === 'warn' ? (this.cssVar('--warn') || '#f59e0b')
                : (this.cssVar('--bad') || '#ef4444');

        // Fill liquid
        ctx.fillStyle = c;
        ctx.globalAlpha = 0.85;
        ctx.beginPath();
        ctx.roundRect(x, fy, tubeW, fillH, 999);
        ctx.fill();
        ctx.globalAlpha = 1;

        // Marker line
        ctx.strokeStyle = c;
        ctx.lineWidth = 2;
        ctx.beginPath();
        ctx.moveTo(x + tubeW + 8, fy);
        ctx.lineTo(w - pad, fy);
        ctx.stroke();

        // Text label
        ctx.fillStyle = this.cssVar('--muted') || '#9bb0d3';
        ctx.font = "700 11px system-ui";
        const txt = `${current.toFixed(1)} ${ref.unit}`;
        ctx.fillText(txt, x + tubeW + 10, Math.max(pad + 12, fy - 6));

        // Normal Range Indicator (Green strip next to tube)
        if (ref.normal) {
            const n0 = y + tubeH * (1 - (ref.normal[0] - minV) / (maxV - minV));
            const n1 = y + tubeH * (1 - (ref.normal[1] - minV) / (maxV - minV));
            ctx.globalAlpha = 0.16;
            ctx.fillStyle = this.cssVar('--good') || '#22c55e';
            ctx.fillRect(x + tubeW + 2, Math.min(n0, n1), 6, Math.abs(n0 - n1));
            ctx.globalAlpha = 1;
        }
    }

    static classify(value, ref) {
        if (!ref || !ref.normal) return 'unknown';
        const [nL, nH] = ref.normal;
        const [wL, wH] = ref.warn || [nL, nH];

        if (value >= nL && value <= nH) return 'normal';
        if (value >= wL && value <= wH) return 'warn';
        return 'critical';
    }
}
