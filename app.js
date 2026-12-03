'use strict';

document.querySelectorAll('[data-table-filter]').forEach((input) => {
  const group = input.dataset.tableFilter;
  const rows = document.querySelectorAll(`[data-search-row="${group}"]`);
  const selectFilters = Array.from(document.querySelectorAll(`[data-table-filter-select="${group}"]`));
  const count = document.querySelector(`[data-table-filter-count="${group}"]`);
  const emptyRow = document.querySelector(`[data-table-filter-empty="${group}"]`);
  const updateRows = () => {
    const term = input.value.trim().toLocaleLowerCase('es');
    let visibleRows = 0;
    rows.forEach((row) => {
      const matchesText = row.textContent.toLocaleLowerCase('es').includes(term);
      const matchesSelects = selectFilters.every((filter) => (
        !filter.value || row.dataset[filter.dataset.tableFilterSelectField] === filter.value
      ));
      row.hidden = !matchesText || !matchesSelects;
      if (!row.hidden) visibleRows += 1;
    });
    if (count) count.textContent = String(visibleRows);
    if (emptyRow) emptyRow.hidden = visibleRows > 0;
  };
  input.addEventListener('input', updateRows);
  selectFilters.forEach((filter) => filter.addEventListener('change', updateRows));
  updateRows();
});

document.querySelectorAll('[data-password-policy-input]').forEach((input) => {
  const field = input.closest('.form-field');
  const policy = field.querySelector('[data-password-policy]');
  const optional = input.dataset.passwordPolicyOptional === 'true';
  const updatePasswordPolicy = () => {
    const password = input.value;
    const rules = {
      length: new TextEncoder().encode(password).length >= 10,
      lowercase: /[a-z]/.test(password),
      uppercase: /[A-Z]/.test(password),
      number: /[0-9]/.test(password),
      symbol: /[^A-Za-z0-9]/.test(password),
    };

    policy.hidden = optional && password.length === 0;
    policy.querySelectorAll('[data-password-rule]').forEach((item) => {
      const valid = rules[item.dataset.passwordRule];
      item.dataset.valid = String(valid);
      item.querySelector('[data-password-rule-status]').textContent = valid ? 'Cumple' : 'Falta';
    });
  };
  input.addEventListener('input', updatePasswordPolicy);
  updatePasswordPolicy();
});

document.querySelectorAll('[data-grade-course-filter]').forEach((select) => {
  const panels = document.querySelectorAll('[data-grade-course-panel]');
  const updateCoursePanel = () => {
    panels.forEach((panel) => {
      panel.hidden = panel.dataset.gradeCoursePanel !== select.value;
    });
    const url = new URL(window.location.href);
    if (select.value) url.searchParams.set('course', select.value);
    window.history.replaceState({}, '', url);
  };
  select.addEventListener('change', updateCoursePanel);
  updateCoursePanel();
});

document.querySelectorAll('[data-enrollment-shift-filter]').forEach((filter) => {
  const group = filter.dataset.enrollmentShiftFilter;
  const items = document.querySelectorAll(`[data-enrollment-shift-item="${group}"]`);
  const buttons = filter.querySelectorAll('[data-shift-filter-value]');

  buttons.forEach((button) => {
    button.addEventListener('click', () => {
      const shift = button.dataset.shiftFilterValue;
      items.forEach((item) => {
        item.hidden = shift !== 'all' && item.dataset.shift !== shift;
      });
      buttons.forEach((filterButton) => {
        filterButton.setAttribute('aria-pressed', String(filterButton === button));
      });
    });
  });
});

document.querySelectorAll('form[data-confirm]').forEach((form) => {
  form.addEventListener('submit', (event) => {
    if (!window.confirm(form.dataset.confirm)) event.preventDefault();
  });
});

const careerSelects = document.querySelectorAll('[data-career-select]');
careerSelects.forEach((careerSelect) => {
  const form = careerSelect.form;
  const updateCareerChoices = () => {
    const careerId = careerSelect.value;
    const teacherSelect = form.querySelector('select[name="teacher_id"]');
    if (teacherSelect) {
      let visibleSelectedTeacher = false;
      Array.from(teacherSelect.options).forEach((option, index) => {
        if (index === 0) return;
        const allowed = option.dataset.careerId === careerId;
        option.hidden = !allowed;
        option.disabled = !allowed;
        if (option.selected && allowed) visibleSelectedTeacher = true;
        if (option.selected && !allowed) option.selected = false;
      });
      if (!visibleSelectedTeacher) teacherSelect.value = '';
    }
    const curriculumSelect = form.querySelector('select[name="curriculum_subject_id"]');
    if (curriculumSelect) {
      Array.from(curriculumSelect.options).forEach((option, index) => {
        if (index === 0) return;
        const allowed = option.dataset.careerId === careerId;
        option.hidden = !allowed;
        option.disabled = !allowed;
        if (option.selected && !allowed) curriculumSelect.value = '0';
      });
    }
    form.querySelectorAll('[data-course-career]').forEach((label) => {
      const allowed = label.dataset.courseCareer === careerId;
      label.hidden = !allowed;
      if (!allowed) {
        const checkbox = label.querySelector('input[type="checkbox"]');
        if (checkbox && !checkbox.disabled) checkbox.checked = false;
      }
    });
    form.dispatchEvent(new Event('careerchange', { bubbles: true }));
  };
  careerSelect.addEventListener('change', updateCareerChoices);
  updateCareerChoices();
});

document.querySelectorAll('#student-form').forEach((form) => {
  const updateCourseAvailability = () => {
    const yearLevel = Number(form.querySelector('[data-year-level]')?.value || 1);
    const completedSubjects = new Set(
      Array.from(form.querySelectorAll('[data-completed-subject-id]:checked'))
        .map((input) => input.dataset.completedSubjectId),
    );
    const verifiedSubjects = new Set(
      Array.from(form.querySelectorAll('[data-verified-subject-id]:checked'))
        .map((input) => input.dataset.verifiedSubjectId),
    );

    form.querySelectorAll('label[data-prerequisite-ids]').forEach((label) => {
      const checkbox = label.querySelector('input[name="course_ids[]"]');
      if (!checkbox) return;
      const prerequisiteIds = label.dataset.prerequisiteIds.split(',').filter(Boolean);
      const prerequisitesMet = prerequisiteIds
        .every((subjectId) => completedSubjects.has(subjectId));
      const externalRequirementMet = !label.dataset.externalSubject
        || verifiedSubjects.has(label.dataset.externalSubject);
      const yearRequirementMet = yearLevel >= Number(label.dataset.minimumYear || 0);
      const alreadyCompleted = label.dataset.courseCompleted === '1';
      checkbox.disabled = (alreadyCompleted || !(prerequisitesMet && externalRequirementMet && yearRequirementMet))
        && !checkbox.checked;
      const prerequisiteNotice = label.querySelector('[data-prerequisite-notice]');
      if (prerequisiteNotice) prerequisiteNotice.hidden = prerequisitesMet;
      const externalNotice = label.querySelector('[data-external-notice]');
      if (externalNotice) externalNotice.hidden = externalRequirementMet;
      const yearNotice = label.querySelector('[data-year-notice]');
      if (yearNotice) yearNotice.hidden = yearRequirementMet;
    });
  };

  form.querySelector('[data-year-level]')?.addEventListener('change', updateCourseAvailability);
  form.querySelectorAll('[data-completed-subject-id], [data-verified-subject-id]').forEach((input) => {
    input.addEventListener('change', updateCourseAvailability);
  });
  form.addEventListener('careerchange', updateCourseAvailability);
  updateCourseAvailability();
});

document.querySelectorAll('select[name="role"]').forEach((roleSelect) => {
  const form = roleSelect.form;
  const updateRoleFields = () => {
    const profile = roleSelect.selectedOptions[0]?.dataset.accessProfile || roleSelect.value;
    const requiresCareer = ['career_coordinator', 'teacher', 'student'].includes(profile);
    const career = form.querySelector('select[name="career_id"]');
    if (career) career.required = requiresCareer;
    const studentFields = form.querySelector('[data-student-profile-fields]');
    if (studentFields) studentFields.hidden = profile !== 'student';
  };
  roleSelect.addEventListener('change', updateRoleFields);
  updateRoleFields();
});

const mobileNavToggle = document.querySelector('#mobileNavToggle');
const sidebar = document.querySelector('.sidebar');
const closeMobileNav = () => {
  sidebar?.classList.remove('open');
  document.querySelector('.sidebar-backdrop')?.remove();
  document.body.classList.remove('nav-open');
  mobileNavToggle?.setAttribute('aria-expanded', 'false');
  mobileNavToggle?.setAttribute('aria-label', 'Abrir navegación');
};

mobileNavToggle?.addEventListener('click', () => {
  if (!sidebar) return;
  const isOpen = sidebar.classList.toggle('open');
  mobileNavToggle.setAttribute('aria-expanded', String(isOpen));
  mobileNavToggle.setAttribute('aria-label', isOpen ? 'Cerrar navegación' : 'Abrir navegación');
  document.body.classList.toggle('nav-open', isOpen);
  document.querySelector('.sidebar-backdrop')?.remove();
  if (isOpen) {
    const backdrop = document.createElement('button');
    backdrop.type = 'button';
    backdrop.className = 'sidebar-backdrop';
    backdrop.setAttribute('aria-label', 'Cerrar navegación');
    backdrop.addEventListener('click', closeMobileNav);
    document.body.append(backdrop);
    sidebar.querySelector('.nav-link')?.focus();
  }
});

document.querySelectorAll('.sidebar .nav-link').forEach((link) => {
  link.addEventListener('click', closeMobileNav);
});

document.addEventListener('keydown', (event) => {
  if (event.key === 'Escape' && sidebar?.classList.contains('open')) {
    closeMobileNav();
    mobileNavToggle?.focus();
  }
});
