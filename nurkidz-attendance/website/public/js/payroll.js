// ===== PAYROLL PAGE (admin sees everyone, others see only themselves) =====
const P = { month: null };

pages.payroll = async root => {
  P.month ??= today().slice(0, 7);
  const { rows, rules } = await api('payroll', { month: P.month });
  put(root, html`<section class="card">
    <div class="card-head">${pager(fmt(P.month + '-01', { month: 'long', year: 'numeric' }))}${csvBtn('payroll', { month: P.month })}</div>
    <p class="notice">This is an estimate of gross pay: basic salary, plus normal work day overtime at ${rules.ot_rate} times (monthly salary ÷ ${rules.days} ÷ ${rules.hours}), minus unpaid leave. It does not calculate EPF, SOCSO, EIS, PCB tax, rest day or holiday pay, allowances, or part-month salary. Absence without approved leave is not deducted. Check every figure before paying.</p>
    ${table(['Member', 'Basic salary', 'Worked', 'Overtime (work day)', 'Rest day / holiday hours', 'Paid leave', 'Unpaid leave', 'OT pay', 'Deduction', 'Gross estimate'],
      rows.map(r => html`<tr><td>${r.name}<small>${r.staff_code}</small></td><td>${money(r.basic)}</td><td>${hm(r.worked)}</td><td>${hm(r.ot_normal)}</td><td>${hm(r.ot_rest)}</td><td>${r.paid_leave}</td><td>${r.unpaid_leave}</td><td>${money(r.ot_pay)}</td><td>${money(r.deduction)}</td><td><strong>${money(r.gross)}</strong></td></tr>`))}
  </section>`);
  on(root, '[data-nav]', b => { const n = +b.dataset.nav; P.month = n ? addMonths(P.month + '-01', n).slice(0, 7) : today().slice(0, 7); route(); });
};
