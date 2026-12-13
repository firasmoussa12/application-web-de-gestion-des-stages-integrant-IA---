import { ChangeDetectionStrategy, Component, ElementRef, Input, OnChanges, Renderer2, inject } from '@angular/core';
import { ALIAS_ICONES, ICONES } from './icons.registry';

const SVG_NS = 'http://www.w3.org/2000/svg';

/**
 * Icône Lucide en SVG inline.
 *   <app-icon name="graduation-cap"></app-icon>
 *   <app-icon [name]="cond ? 'loader-circle spin' : 'check'"></app-icon>
 * Les mots qui suivent le nom (ex. « spin ») sont ajoutés comme classes CSS.
 * La taille suit la police (1em) ; la couleur suit currentColor.
 * Décorative par défaut (aria-hidden) ; fournir [label] pour une icône porteuse de sens.
 */
@Component({
  selector: 'app-icon',
  standalone: true,
  template: '',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class IconComponent implements OnChanges {
  @Input({ required: true }) name = '';
  @Input() strokeWidth: number | string = 2;
  @Input() label = '';

  private hote = inject(ElementRef<HTMLElement>);
  private r = inject(Renderer2);
  private classesAjoutees: string[] = [];

  ngOnChanges(): void {
    const el = this.hote.nativeElement as HTMLElement;
    const [brut, ...classes] = (this.name || '').trim().split(/\s+/);
    const nom = ALIAS_ICONES[brut] ?? brut;
    const noeuds = ICONES[nom] ?? ICONES['circle-dashed'];

    // Classes supplémentaires (« spin », « lu »…)
    this.classesAjoutees.forEach((c) => this.r.removeClass(el, c));
    classes.forEach((c) => this.r.addClass(el, c));
    this.classesAjoutees = classes;

    // Accessibilité
    if (this.label) {
      this.r.setAttribute(el, 'role', 'img');
      this.r.setAttribute(el, 'aria-label', this.label);
      this.r.removeAttribute(el, 'aria-hidden');
    } else {
      this.r.setAttribute(el, 'aria-hidden', 'true');
    }

    // Dessin du SVG
    while (el.firstChild) {
      this.r.removeChild(el, el.firstChild);
    }
    const svg = this.r.createElement('svg', SVG_NS) as SVGElement;
    const attributs: Record<string, string> = {
      viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', 'stroke-width': String(this.strokeWidth),
      'stroke-linecap': 'round', 'stroke-linejoin': 'round', focusable: 'false',
    };
    Object.entries(attributs).forEach(([k, v]) => this.r.setAttribute(svg, k, v));
    for (const [balise, attrs] of noeuds) {
      const enfant = this.r.createElement(balise, SVG_NS);
      Object.entries(attrs).forEach(([k, v]) => this.r.setAttribute(enfant, k, String(v)));
      this.r.appendChild(svg, enfant);
    }
    this.r.appendChild(el, svg);
  }
}
