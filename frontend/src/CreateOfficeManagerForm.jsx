import { useState } from "react";

const emptyFields = {
  firstName: "",
  lastName: "",
  email: "",
};

export default function CreateOfficeManagerForm({ onCreate }) {
  const [fields, setFields] = useState(emptyFields);
  const [errors, setErrors] = useState({});
  const [formError, setFormError] = useState("");
  const [temporaryPassword, setTemporaryPassword] = useState("");
  const [submitting, setSubmitting] = useState(false);

  function updateField(event) {
    const { name, value } = event.target;
    setFields((current) => ({ ...current, [name]: value }));
    setErrors((current) => ({ ...current, [name]: "" }));
    setFormError("");
    setTemporaryPassword("");
  }

  async function handleSubmit(event) {
    event.preventDefault();

    const values = {
      firstName: fields.firstName.trim(),
      lastName: fields.lastName.trim(),
      email: fields.email.trim(),
    };

    const nextErrors = {};
    if (!values.firstName) nextErrors.firstName = "Enter a first name.";
    if (!values.lastName) nextErrors.lastName = "Enter a last name.";
    if (!values.email) {
      nextErrors.email = "Enter an email address.";
    } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(values.email)) {
      nextErrors.email = "Enter a valid email address.";
    }

    setErrors(nextErrors);
    setFormError("");

    if (Object.keys(nextErrors).length > 0) return;

    if (!onCreate) {
      setFormError("Account creation is not available yet.");
      return;
    }

    setSubmitting(true);

    try {
      const result = await onCreate(values);
      setTemporaryPassword(result.temporaryPassword);
      setFields(emptyFields);
    } catch (error) {
      setFormError(error.message || "Could not create the account.");
    } finally {
      setSubmitting(false);
    }
  }

  return (
    <section className="mt-8 rounded-xl border border-purple-100 bg-white p-6">
      <h2 className="text-xl font-semibold text-[#6335d1]">
        Create Office Manager
      </h2>
      <p className="mt-2 text-sm text-gray-600">
        Enter the new Office Manager&apos;s details.
      </p>

      <form onSubmit={handleSubmit} noValidate className="mt-6 grid gap-5">
        {[
          { name: "firstName", label: "First name", type: "text" },
          { name: "lastName", label: "Last name", type: "text" },
          { name: "email", label: "Email address", type: "email" },
        ].map(({ name, label, type }) => (
          <label key={name} className="block">
            <span className="mb-2 block font-medium text-gray-700">
              {label} *
            </span>
            <input
              name={name}
              type={type}
              value={fields[name]}
              onChange={updateField}
              disabled={submitting}
              aria-invalid={Boolean(errors[name])}
              aria-describedby={errors[name] ? `${name}-error` : undefined}
              className="w-full rounded-lg border border-gray-300 px-4 py-3 focus:outline-2 focus:outline-[#6335d1]"
            />
            {errors[name] && (
              <span
                id={`${name}-error`}
                className="mt-1 block text-sm text-red-700"
              >
                {errors[name]}
              </span>
            )}
          </label>
        ))}

        {formError && (
          <p role="alert" className="text-sm text-red-700">
            {formError}
          </p>
        )}

        {temporaryPassword && (
          <p role="status" className="rounded-lg bg-green-50 p-4 text-green-800">
            Office Manager created. Temporary password:{" "}
            <strong>{temporaryPassword}</strong>
          </p>
        )}

        <button
          type="submit"
          disabled={submitting}
          className="w-fit rounded-lg bg-[#6335d1] px-5 py-3 font-semibold text-white disabled:opacity-50"
        >
          {submitting ? "Creating..." : "Create Office Manager"}
        </button>
      </form>
    </section>
  );
}