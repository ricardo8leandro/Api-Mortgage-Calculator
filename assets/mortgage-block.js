(function () {
  const { registerBlockType } = wp.blocks;
  const { useState, useMemo } = wp.element;
  const { TextControl, Button, Notice, Spinner, RadioControl } = wp.components;

  function clampNumber(v) {
    const n = parseFloat(v);
    return isFinite(n) ? n : NaN;
  }

  function SimulatorUI({ container }) {
    const calcUrl  = container?.dataset?.endpointCalc    || (window.mcaBlock?.endpoints?.calculate) || '/wp-json/mortgage/v1/block-calculate';
    const schedUrl = container?.dataset?.endpointSchedule || (window.mcaBlock?.endpoints?.schedule)  || '/wp-json/mortgage/v1/block-schedule';
    const token    = container?.dataset?.mcaToken || '';

    const [loanAmount, setLoanAmount] = useState('');
    const [durationMode, setDurationMode] = useState('years');
    const [durationYears, setDurationYears] = useState('');
    const [durationMonths, setDurationMonths] = useState('');

    const [rateType, setRateType] = useState('fixed');
    const [rate, setRate] = useState('');
    const [indexRate, setIndexRate] = useState('');
    const [spread, setSpread] = useState('');

    const [loading, setLoading] = useState(false);
    const [error, setError] = useState(null);
    const [result, setResult] = useState(null);
    const [csvLoading, setCsvLoading] = useState(false);

    const payload = useMemo(() => {
      const base = { loan_amount: clampNumber(loanAmount), type: rateType };
      if (durationMode === 'years') {
        base.duration_years = parseInt(durationYears, 10);
      } else {
        base.duration_months = parseInt(durationMonths, 10);
      }
      if (rateType === 'fixed') {
        base.rate = clampNumber(rate);
      } else {
        base.index_rate = clampNumber(indexRate);
        base.spread = clampNumber(spread);
      }
      return base;
    }, [loanAmount, durationMode, durationYears, durationMonths, rateType, rate, indexRate, spread]);

    function validate() {
      const errs = {};
      if (!payload.loan_amount || payload.loan_amount <= 0) errs.loan_amount = 'Informe um montante válido (> 0).';
      if (durationMode === 'years') {
        if (!payload.duration_years || payload.duration_years <= 0) errs.duration = 'Informe anos (> 0).';
      } else {
        if (!payload.duration_months || payload.duration_months <= 0) errs.duration = 'Informe meses (> 0).';
      }
      if (rateType === 'fixed') {
        if (isNaN(payload.rate) || payload.rate < 0) errs.rate = 'Informe TAN (em %) válida (>= 0).';
      } else {
        if (isNaN(payload.index_rate)) errs.index_rate = 'Informe o indexante (em %).';
        if (isNaN(payload.spread)) errs.spread = 'Informe o spread (em %).';
      }
      return errs;
    }

    async function onCalculate(e) {
      e?.preventDefault?.();
      setError(null);
      setResult(null);
      const errs = validate();
      if (Object.keys(errs).length) {
        setError({ message: 'Por favor corrija os campos destacados.', details: errs });
        return;
      }
      setLoading(true);
      try {
        const res = await fetch(calcUrl, {
          method: 'POST',
          credentials: 'same-origin',
          headers: {
            'Content-Type': 'application/json',
            'X-MCA-SIG': token,
          },
          body: JSON.stringify(payload),
        });
        const ct = res.headers.get('content-type') || '';
        const data = ct.includes('application/json') ? await res.json() : await res.text();

        if (!res.ok) {
          if (data && data.errors) {
            setError({ message: data.message || 'Erro de validação', details: data.errors });
          } else if (data && data.message) {
            setError({ message: data.message });
          } else {
            setError({ message: 'Erro na requisição' });
          }
          return;
        }
        setResult(data);
      } catch (err) {
        setError({ message: 'Falha de rede. Tente novamente.' });
      } finally {
        setLoading(false);
      }
    }

    async function onExportCSV() {
      const errs = validate();
      if (Object.keys(errs).length) {
        setError({ message: 'Corrija os campos antes de exportar o CSV.', details: errs });
        return;
      }
      setCsvLoading(true);
      try {
        const url = schedUrl + '?format=csv';
        const res = await fetch(url, {
          method: 'POST',
          credentials: 'same-origin',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'text/csv',
            'X-MCA-SIG': token,
          },
          body: JSON.stringify(payload),
        });
        if (!res.ok) {
          const txt = await res.text();
          setError({ message: txt || 'Erro ao gerar CSV.' });
          return;
        }
        const blob = await res.blob();
        const a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        const now = new Date();
        const ts = now.toISOString().replace(/[:.]/g, '-');
        a.download = `amortization_${ts}.csv`;
        document.body.appendChild(a);
        a.click();
        a.remove();
        URL.revokeObjectURL(a.href);
      } catch (e) {
        setError({ message: 'Falha de rede ao baixar CSV.' });
      } finally {
        setCsvLoading(false);
      }
    }

    function FieldError({ name }) {
      const details = error?.details || {};
      if (!details[name]) return null;
      return wp.element.createElement('div', { className: 'mca-field-error' }, details[name]);
    }

    return wp.element.createElement(
      'div',
      { className: 'mca-card' },
      wp.element.createElement('h3', { className: 'mca-title' }, 'Simulador de Hipoteca'),
      error && wp.element.createElement(Notice, { status: 'error', isDismissible: true, onRemove: () => setError(null) }, error.message),

      wp.element.createElement('form', { className: 'mca-form', onSubmit: onCalculate },
        wp.element.createElement('div', { className: 'mca-grid' },

          wp.element.createElement('div', { className: 'mca-field' },
            wp.element.createElement(TextControl, {
              label: 'Montante (€)',
              type: 'number',
              step: '0.01',
              value: loanAmount,
              onChange: setLoanAmount,
              placeholder: 'Ex.: 200000'
            }),
            wp.element.createElement(FieldError, { name: 'loan_amount' })
          ),

          wp.element.createElement('div', { className: 'mca-field' },
            wp.element.createElement(RadioControl, {
              label: 'Prazo',
              selected: durationMode,
              options: [
                { label: 'Anos', value: 'years' },
                { label: 'Meses', value: 'months' },
              ],
              onChange: setDurationMode
            }),
            wp.element.createElement('div', { className: 'mca-inline' },
              durationMode === 'years'
                ? wp.element.createElement(TextControl, {
                    label: 'Anos',
                    type: 'number',
                    value: durationYears,
                    onChange: setDurationYears,
                    placeholder: 'Ex.: 30'
                  })
                : wp.element.createElement(TextControl, {
                    label: 'Meses',
                    type: 'number',
                    value: durationMonths,
                    onChange: setDurationMonths,
                    placeholder: 'Ex.: 360'
                  })
            ),
            wp.element.createElement(FieldError, { name: 'duration' })
          ),

          wp.element.createElement('div', { className: 'mca-field' },
            wp.element.createElement(RadioControl, {
              label: 'Tipo de taxa',
              selected: rateType,
              options: [
                { label: 'Fixa', value: 'fixed' },
                { label: 'Variável', value: 'variable' },
              ],
              onChange: setRateType
            }),
            rateType === 'fixed'
              ? wp.element.createElement('div', null,
                  wp.element.createElement(TextControl, {
                    label: 'TAN fixa (%)',
                    type: 'number',
                    step: '0.01',
                    value: rate,
                    onChange: setRate,
                    placeholder: 'Ex.: 3.0'
                  }),
                  wp.element.createElement(FieldError, { name: 'rate' })
                )
              : wp.element.createElement('div', { className: 'mca-inline' },
                  wp.element.createElement('div', { className: 'mca-subfield' },
                    wp.element.createElement(TextControl, {
                      label: 'Indexante (%)',
                      type: 'number',
                      step: '0.01',
                      value: indexRate,
                      onChange: setIndexRate,
                      placeholder: 'Ex.: 1.0'
                    }),
                    wp.element.createElement(FieldError, { name: 'index_rate' })
                  ),
                  wp.element.createElement('div', { className: 'mca-subfield' },
                    wp.element.createElement(TextControl, {
                      label: 'Spread (%)',
                      type: 'number',
                      step: '0.01',
                      value: spread,
                      onChange: setSpread,
                      placeholder: 'Ex.: 1.5'
                    }),
                    wp.element.createElement(FieldError, { name: 'spread' })
                  )
                )
          )
        ),

        wp.element.createElement('div', { className: 'mca-actions' },
          wp.element.createElement(Button, { isPrimary: true, type: 'submit', disabled: loading }, loading ? wp.element.createElement(Spinner, null) : 'Calcular'),
          wp.element.createElement(Button, { variant: 'secondary', onClick: onExportCSV, disabled: csvLoading }, csvLoading ? 'Gerando...' : 'Exportar CSV')
        )
      ),

      result && wp.element.createElement('div', { className: 'mca-result' },
        wp.element.createElement('div', { className: 'mca-result-item' },
          wp.element.createElement('span', { className: 'mca-result-label' }, 'Prestação mensal'),
          wp.element.createElement('span', { className: 'mca-result-value' }, `€ ${result.monthly_payment}`)
        ),
        wp.element.createElement('div', { className: 'mca-result-grid' },
          wp.element.createElement('div', null, wp.element.createElement('strong', null, 'Montante: '), `€ ${Number(result.loan_amount).toLocaleString()}`),
          wp.element.createElement('div', null, wp.element.createElement('strong', null, 'Prazo: '), `${result.duration_months} meses`),
          wp.element.createElement('div', null, wp.element.createElement('strong', null, 'TAN: '), `${result.annual_rate}%`)
        ),
        wp.element.createElement('div', { className: 'mca-meta' },
          wp.element.createElement('small', null, result?.metadata?.formula)
        )
      )
    );
  }

  registerBlockType('mca/simulador-hipoteca', {
    title: 'Simulador de Hipoteca',
    icon: 'calculator',
    category: 'widgets',
    edit: function () {
      return wp.element.createElement('div', { className: 'mca-block-editor' }, 'Simulador de Hipoteca — visualize no front-end.');
    },
    save: function () {
      return null;
    }
  });

  function bootFrontend() {
    const containers = document.querySelectorAll('.mca-mortgage-block');
    if (!containers.length) return;

    const ReactDOM = window.ReactDOM;
    containers.forEach((container) => {
      const el = wp.element.createElement(SimulatorUI, { container });
      if (ReactDOM && ReactDOM.createRoot) {
        const root = ReactDOM.createRoot(container);
        root.render(el);
      } else if (ReactDOM && ReactDOM.render) {
        ReactDOM.render(el, container);
      } else {
        wp.element.render(el, container);
      }
    });
  }

  if (document.readyState === 'complete' || document.readyState === 'interactive') {
    setTimeout(bootFrontend, 0);
  } else {
    document.addEventListener('DOMContentLoaded', bootFrontend);
  }
})();