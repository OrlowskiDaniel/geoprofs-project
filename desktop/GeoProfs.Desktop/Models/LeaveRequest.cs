using System;
using System.ComponentModel;
using System.Runtime.CompilerServices;
using System.Text.Json.Serialization;

namespace GeoProfs.Desktop.Models
{
    public class LeaveRequest : INotifyPropertyChanged
    {
        public int Id { get; set; }

        [JsonPropertyName("user_id")]
        public int UserId { get; set; }

        [JsonPropertyName("leave_type")]
        public LeaveRequestType? LeaveType { get; set; }

        [JsonPropertyName("user")]
        public LeaveRequestUser? User { get; set; }

        [JsonPropertyName("status")]
        public LeaveRequestStatus? StatusInfo { get; set; }

        [JsonPropertyName("start_date")]
        public DateTime StartDate { get; set; }

        [JsonPropertyName("end_date")]
        public DateTime EndDate { get; set; }

        [JsonPropertyName("reason")]
        public string Reason { get; set; } = string.Empty;

        [JsonPropertyName("created_at")]
        public DateTime RequestedAt { get; set; }

        [JsonPropertyName("rejection_reason")]
        public string? RejectionReason { get; set; }

        private bool _isSelected;

        [JsonIgnore]
        public bool IsSelected
        {
            get => _isSelected;
            set
            {
                if (_isSelected == value) return;
                _isSelected = value;
                OnPropertyChanged();
            }
        }

        [JsonIgnore]
        public string EmployeeName
        {
            get
            {
                if (!string.IsNullOrWhiteSpace(User?.Name))
                    return User.Name;

                var name = $"{User?.FirstName} {User?.LastName}".Trim();
                if (!string.IsNullOrWhiteSpace(name))
                    return name;

                return UserId > 0 ? $"Employee #{UserId}" : "Unknown employee";
            }
        }

        [JsonIgnore]
        public string LeaveDescription =>
            !string.IsNullOrWhiteSpace(LeaveType?.Name) ? LeaveType.Name : Reason;

        [JsonIgnore]
        public string Status =>
            StatusInfo?.Name ?? "Unknown";

        public event PropertyChangedEventHandler? PropertyChanged;

        protected void OnPropertyChanged(
            [CallerMemberName] string? propertyName = null)
        {
            PropertyChanged?.Invoke(
                this,
                new PropertyChangedEventArgs(propertyName)
            );
        }
    }

    public class LeaveRequestUser
    {
        public int Id { get; set; }

        public string Name { get; set; } = string.Empty;

        [JsonPropertyName("first_name")]
        public string FirstName { get; set; } = string.Empty;

        [JsonPropertyName("last_name")]
        public string LastName { get; set; } = string.Empty;

        public string? Email { get; set; }
    }

    public class LeaveRequestStatus
    {
        public int Id { get; set; }

        public string Name { get; set; } = string.Empty;
    }

    public class LeaveRequestType
    {
        public int Id { get; set; }

        public string Name { get; set; } = string.Empty;
    }
}
