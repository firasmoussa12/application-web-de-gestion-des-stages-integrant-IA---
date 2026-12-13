import { ChangeDetectionStrategy, Component, Input } from '@angular/core';
import { IconComponent } from './icon.component';

/**
 * État vide professionnel : icône dans un halo, titre, explication et action facultative.
 *   <app-empty-state icon="inbox" titre="Aucune demande" texte="…">
 *     <a class="btn" routerLink="…">Action</a>
 *   </app-empty-state>
 */
@Component({
  selector: 'app-empty-state',
  standalone: true,
  imports: [IconComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="empty-state empty-rich" [class.compact]="compact">
      <span class="empty-halo"><app-icon [name]="icon"></app-icon></span>
      <b>{{ titre }}</b>
      @if (texte) { <p>{{ texte }}</p> }
      <div class="empty-actions"><ng-content></ng-content></div>
    </div>
  `,
})
export class EmptyStateComponent {
  @Input() icon = 'inbox';
  @Input() titre = 'Rien à afficher';
  @Input() texte = '';
  @Input() compact = false;
}
