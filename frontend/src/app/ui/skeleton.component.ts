import { ChangeDetectionStrategy, Component, Input } from '@angular/core';

/**
 * Squelettes de chargement réutilisables.
 *   <app-skeleton variant="stats" [count]="4"></app-skeleton>
 *   <app-skeleton variant="table" [count]="5"></app-skeleton>
 * Variantes : stats · cards · table · list · chart · page
 */
@Component({
  selector: 'app-skeleton',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  host: { 'aria-busy': 'true', 'aria-live': 'polite', role: 'status' },
  template: `
    <span class="sr-only">Chargement en cours…</span>
    @switch (variant) {
      @case ('stats') {
        <div class="stat-grid">
          @for (i of items; track i) {
            <div class="stat sk-card"><span class="sk sk-icon"></span><div class="sk-col"><span class="sk sk-line" style="width:55%"></span><span class="sk sk-value"></span><span class="sk sk-line" style="width:70%"></span></div></div>
          }
        </div>
      }
      @case ('cards') {
        <div class="people-cards">
          @for (i of items; track i) {
            <div class="person-card sk-card"><div class="sk-row"><span class="sk sk-circle" style="width:40px;height:40px"></span><span class="sk sk-line" style="width:30%"></span></div><span class="sk sk-title" style="width:60%"></span><span class="sk sk-line"></span><span class="sk sk-line" style="width:80%"></span><span class="sk sk-line" style="height:6px;margin-top:.5rem"></span></div>
          }
        </div>
      }
      @case ('table') {
        <div class="sk-table">
          @for (i of items; track i) {
            <div class="sk-row"><span class="sk sk-circle" style="width:34px;height:34px"></span><span class="sk sk-line" style="width:24%"></span><span class="sk sk-line" style="width:18%"></span><span class="sk sk-line" style="width:22%"></span><span class="sk sk-pill"></span></div>
          }
        </div>
      }
      @case ('chart') {
        <div class="sk-chart">@for (h of barres; track $index) {<span class="sk" [style.height.%]="h"></span>}</div>
      }
      @case ('page') {
        <div class="sk sk-hero"></div>
        <div class="stat-grid">@for (i of items; track i) {<div class="sk" style="height:104px;border-radius:var(--radius-lg)"></div>}</div>
        <div class="grid-2"><div class="sk" style="height:260px;border-radius:var(--radius-lg)"></div><div class="sk" style="height:260px;border-radius:var(--radius-lg)"></div></div>
      }
      @default {
        <div class="skeleton-list">
          @for (i of items; track i) {
            <div class="sk-row"><span class="sk" style="width:36px;height:36px;border-radius:10px"></span><div class="sk-col"><span class="sk sk-line" style="width:60%"></span><span class="sk sk-line" style="width:35%"></span></div></div>
          }
        </div>
      }
    }
  `,
})
export class SkeletonComponent {
  @Input() variant: 'stats' | 'cards' | 'table' | 'list' | 'chart' | 'page' = 'list';
  @Input() set count(n: number) { this.items = Array.from({ length: n }, (_, i) => i); }
  items = [0, 1, 2, 3];
  barres = [45, 70, 55, 85, 40, 65, 75];
}
