using System;
using System.Collections.Generic;
using System.Text.Json.Serialization;

namespace GeoProfs.Desktop.Models
{
    public class StaffingPlanningResponse
    {
        public string Department { get; set; } = "";

        public string Date { get; set; } = "";

        public string DateEnd { get; set; } = "";

        public int TotalEmployees { get; set; }

        public int Present { get; set; }

        public int Absent { get; set; }

        public string MinimumPresence { get; set; } = "";

        public bool MinimumMet { get; set; }

        public List<DailyStaffing> Days { get; set; } = new();
    }

    public class DailyStaffing
    {
        public DateTime Date { get; set; }

        [JsonPropertyName("total_employees")]
        public int TotalEmployees { get; set; }

        public int Present { get; set; }

        public int Absent { get; set; }

        public int MinimumPresence { get; set; }

        public bool MinimumMet { get; set; }

        [JsonPropertyName("absent_employees")]
        public List<AbsentEmployee> AbsentEmployees { get; set; } = new();
    }

    public class AbsentEmployee
    {
        public int Id { get; set; }

        [JsonPropertyName("first_name")]
        public string FirstName { get; set; } = string.Empty;

        [JsonPropertyName("last_name")]
        public string LastName { get; set; } = string.Empty;

        public string DisplayName => $"{FirstName} {LastName}".Trim();
    }
}