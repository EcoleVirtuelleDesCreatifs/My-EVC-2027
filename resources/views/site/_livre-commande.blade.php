@php($n0 = $r->numerique())
@php($p0 = $zones->isNotEmpty())
@php($choix = ! $n0 || ($p0 && old('support') === 'papier') ? 'papier' : 'numerique')
@php($zone0 = (int) old('zone', $zones->count() === 1 ? $zones->first()->id : 0))
@if ($n0 && $p0)
  <fieldset class="lv-choix mb-3"><legend class="form-label">Format</legend>
    <label class="choice"><input type="radio" name="support" value="numerique" @checked($choix === 'numerique')><span><b>Numérique</b><small>{{ fcfa($r->prix('numerique', true)) }} · reçu par e-mail</small></span></label>
    <label class="choice"><input type="radio" name="support" value="papier" @checked($choix === 'papier')><span><b>Imprimé</b><small>{{ fcfa($r->prix('papier', true)) }} · livré ou à retirer</small></span></label>
  </fieldset>
@else
  <input type="hidden" name="support" value="{{ $choix }}">
  @if ($r->papier() && ! $p0)<p class="small text-muted-evc">Le livre imprimé est épuisé pour le moment.</p>@endif
@endif
@if ($p0)
<div id="lv-papier">
  <div class="mb-3"><label class="form-label" for="lv-qte">Nombre d’exemplaires</label><select class="form-select" id="lv-qte" name="quantite">@foreach (range(1, $r->maxExemplaires()) as $i)<option @selected((int) old('quantite', 1) === $i)>{{ $i }}</option>@endforeach</select>@error('quantite')<div class="small text-danger mt-1">{{ $message }}</div>@enderror</div>
  <div class="mb-3"><label class="form-label" for="lv-zone">Livraison ou retrait</label><select class="form-select @error('zone') is-invalid @enderror" id="lv-zone" name="zone"><option value="">Choisir…</option>@foreach ($zones as $z)<option value="{{ $z->id }}" data-retrait="{{ (int) $z->pickup }}" data-etranger="{{ (int) $z->abroad }}" @selected($zone0 === $z->id)>{{ $z->libelle() }}</option>@endforeach</select>@error('zone')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
  <div class="mb-3"><label class="form-label" for="lv-tel">Téléphone</label><input class="form-control @error('telephone') is-invalid @enderror" id="lv-tel" type="tel" name="telephone" value="{{ old('telephone') }}" maxlength="30" autocomplete="tel">@error('telephone')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
  <div id="lv-lieu">
    @if ($zones->contains('abroad', true))<div class="mb-3" id="lv-etr"><label class="form-label" for="lv-pays">Pays</label><input class="form-control @error('pays') is-invalid @enderror" id="lv-pays" name="pays" value="{{ old('pays') }}" maxlength="80" autocomplete="country-name">@error('pays')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>@endif
    <div class="mb-3"><label class="form-label" for="lv-ville">Ville ou commune</label><input class="form-control @error('ville') is-invalid @enderror" id="lv-ville" name="ville" value="{{ old('ville') }}" maxlength="100" autocomplete="address-level2">@error('ville')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
    <div class="mb-3"><label class="form-label" for="lv-adr">Adresse de livraison</label><input class="form-control @error('adresse') is-invalid @enderror" id="lv-adr" name="adresse" value="{{ old('adresse') }}" maxlength="250" placeholder="Quartier, rue, repère" autocomplete="street-address">@error('adresse')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
  </div>
  <div class="mb-3"><label class="form-label" for="lv-prec">Précisions (facultatif)</label><input class="form-control" id="lv-prec" name="precision" value="{{ old('precision') }}" maxlength="300"></div>
</div>
@endif
<dl class="lv-total" aria-live="polite">
  <div><dt>Livre</dt><dd data-m="0">{{ $n0 ? fcfa($grille['numerique'][0]) : '—' }}</dd></div>
  <div data-l="1" @if ($n0) hidden @endif><dt>Livraison</dt><dd data-m="1">—</dd></div>
  <div data-l="2"><dt>Frais de paiement en ligne</dt><dd data-m="2">{{ $n0 ? fcfa($grille['numerique'][2]) : '—' }}</dd></div>
  <div><dt>Total à payer</dt><dd data-m="3">{{ $n0 ? fcfa($grille['numerique'][3]) : '—' }}</dd></div>
</dl>
<button class="btn btn-evc btn-lg w-100" type="submit" id="lv-payer">{{ $n0 && ! $p0 ? 'Payer '.fcfa($grille['numerique'][3]) : 'Payer' }}</button>
@if ($p0)
@push('scripts')
<script>
(() => {
  const G = @json($grille), $ = id => document.getElementById(id), f = $('lv-payer').form, m = n => n.toLocaleString('fr-FR').replace(/\s/g, ' ') + ' FCFA';
  const maj = () => {
    const papier = f.elements.support.value === 'papier', z = $('lv-zone'), retrait = z.selectedOptions[0]?.dataset.retrait === '1';
    $('lv-papier').hidden = !papier; $('lv-lieu').hidden = retrait;
    z.required = $('lv-tel').required = papier; $('lv-ville').required = $('lv-adr').required = papier && !retrait;
    const etr = z.selectedOptions[0]?.dataset.etranger === '1';
    if ($('lv-etr')) { $('lv-etr').hidden = !etr; $('lv-pays').required = papier && etr && !retrait; }
    const l = papier ? G.papier[z.value]?.[$('lv-qte').value] : G.numerique;
    f.querySelectorAll('[data-m]').forEach(d => { d.textContent = l ? m(l[d.dataset.m]) : '—'; });
    f.querySelector('[data-l="1"]').hidden = !papier; f.querySelector('[data-l="2"]').hidden = !!l && !l[2];
    $('lv-payer').textContent = l ? 'Payer ' + m(l[3]) : 'Payer';
  };
  f.addEventListener('change', maj); maj();
})();
</script>
@endpush
@endif
