import React, { useState } from 'react';
import { SubmissionError } from '../../utils/dataAccess';

export default function Form({ initialValues = {}, onSubmit }) {
  const [changes, setChanges] = useState({});
  const [errors, setErrors] = useState({});
  const [pending, setPending] = useState(false);
  const values = { title: '', description: '', public: false, ...initialValues, ...changes };

  async function submit(event) {
    event.preventDefault();
    setPending(true);
    setErrors({});
    try {
      await onSubmit(values);
    } catch (error) {
      if (!(error instanceof SubmissionError)) throw error;
      setErrors(error.errors);
    } finally {
      setPending(false);
    }
  }

  return (
    <form onSubmit={submit}>
      {['title', 'description', 'public'].map(name => {
        const checkbox = name === 'public';
        return (
          <div className="mb-3" key={name}>
            <label htmlFor={'program_' + name}>{name}</label>
            <input id={'program_' + name} name={name} required={name === 'title'}
              type={checkbox ? 'checkbox' : 'text'}
              className={(checkbox ? 'form-check-input' : 'form-control') + (errors[name] ? ' is-invalid' : '')}
              aria-invalid={Boolean(errors[name])}
              {...(checkbox ? { checked: Boolean(values[name]) } : { value: values[name] ?? '' })}
              onChange={({ target }) => setChanges({ ...changes, [name]: checkbox ? target.checked : target.value })}
            />
            {errors[name] && <div className="invalid-feedback">{errors[name]}</div>}
          </div>
        );
      })}
      <button disabled={pending} type="submit" className="btn btn-success">Submit</button>
    </form>
  );
}
